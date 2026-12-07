<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\DocumentIssuances\DocumentIssuanceResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Modules\Registrar\Filament\Resources\Sections\Pages\ViewSection;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\DocumentService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\ReportCardService;
use App\Modules\Registrar\Services\TranscriptService;
use App\Modules\Students\Filament\Resources\Students\Pages\ViewStudent;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

class DocumentsTest extends RegistrarTestCase
{
    private function gradedGrade4(Student $student, array $finals): Enrollment
    {
        $g4 = $this->level('G4');
        $this->curriculum($g4, TermType::FullYear, array_keys($finals));
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->fullYear, $g4, null, $this->section($g4, 'Mabini'));

        foreach ($enrollment->subjects()->with('subject')->get() as $subject) {
            foreach (['q1', 'q2', 'q3', 'q4'] as $q) {
                app(GradingService::class)->encode($subject, $q, $finals[$subject->subject->code]);
            }
        }

        return $enrollment;
    }

    /** College BSEd 1st sem: GE1 (3 units) 1.50, PE1 (2 units) 2.00, NSTP (3 units) 5.00 */
    private function gradedCollege(Student $student): Enrollment
    {
        $col = $this->level('COL1');
        $bsed = $this->program('BSEd', Department::College);
        $this->curriculum($col, TermType::FirstSemester, ['GE1', 'PE1', 'NSTP'], $bsed);
        \App\Modules\Registrar\Models\Subject::query()->where('code', 'PE1')->update(['units' => 2]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $col, $bsed);

        $grades = ['GE1' => 1.50, 'PE1' => 2.00, 'NSTP' => 5.00];
        foreach ($enrollment->subjects()->with('subject')->get() as $subject) {
            foreach (['prelim', 'midterm', 'final'] as $p) {
                app(GradingService::class)->encode($subject, $p, $this->collegePercent($grades[$subject->subject->code]));
            }
        }

        return $enrollment;
    }

    public function test_report_card_general_average_and_descriptor(): void
    {
        $enrollment = $this->gradedGrade4(Student::factory()->create(), ['MATH4' => 91, 'ENG4' => 88, 'SCI4' => 86]);

        $card = app(ReportCardService::class)->build($enrollment);

        $this->assertSame(88.0, $card['average']); // (91+88+86)/3 = 88.33 -> 88
        $this->assertSame('Very Satisfactory', $card['descriptor']);
        $this->assertCount(3, $card['rows']);
        $this->assertSame(['q1', 'q2', 'q3', 'q4'], array_keys($card['periods']));
    }

    public function test_report_card_has_no_average_until_every_subject_is_graded(): void
    {
        $g4 = $this->level('G4');
        $this->curriculum($g4, TermType::FullYear, ['MATH4', 'ENG4']);
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->fullYear, $g4);

        $this->assertNull(app(ReportCardService::class)->build($enrollment)['average']);
    }

    public function test_transcript_computes_unit_weighted_gwa_and_units_earned(): void
    {
        $student = Student::factory()->create();
        $this->gradedCollege($student);

        $tor = app(TranscriptService::class)->build($student);

        $this->assertTrue($tor['isCollege']);
        $this->assertSame('Transcript of Records', $tor['title']);
        $this->assertSame(5.0, $tor['unitsEarned']);          // GE1 3 + PE1 2; NSTP failed
        $this->assertSame(2.94, $tor['gwa']);                 // (1.5*3 + 2*2 + 5*3) / 8 = 2.9375
        $this->assertCount(1, $tor['terms']);
    }

    public function test_issuing_assigns_a_control_number_and_logs_the_issuer(): void
    {
        $this->travelTo('2026-11-28 09:00');
        $user = $this->userWithRole('registrar');
        $student = Student::factory()->create();
        $this->gradedCollege($student);

        $first = app(DocumentService::class)->issue(DocumentType::Transcript, $student, null, 'Scholarship', $user);
        $second = app(DocumentService::class)->issue(DocumentType::GoodMoral, $student, null, null, $user);

        $this->assertSame(sprintf('TOR-2026-%06d', $first->id), $first->control_no);
        $this->assertStringStartsWith('GMC-2026-', $second->control_no);
        $this->assertSame($user->id, $first->issued_by);
        $this->assertSame('Scholarship', $first->purpose);
    }

    public function test_certificate_of_enrollment_needs_a_current_enrollment(): void
    {
        $student = Student::factory()->create();
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G2'));
        app(EnrollmentService::class)->withdraw($enrollment, 'Transferred');

        $this->expectException(ValidationException::class);
        app(DocumentService::class)->issue(DocumentType::EnrollmentCertificate, $student, $enrollment->fresh(), null, null);
    }

    public function test_transcript_needs_at_least_one_enrollment(): void
    {
        $this->expectException(ValidationException::class);
        app(DocumentService::class)->issue(DocumentType::Transcript, Student::factory()->create(), null, null, null);
    }

    public function test_certificate_text_names_the_student_level_and_control_number(): void
    {
        $student = Student::factory()->create(['first_name' => 'Maria', 'middle_name' => 'Luna', 'last_name' => 'Reyes']);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G9'));
        $issuance = app(DocumentService::class)->issue(DocumentType::EnrollmentCertificate, $student, $enrollment, 'Bank requirement', null);

        $service = app(DocumentService::class);
        $html = view($issuance->type->view(), [...$service->issuanceData($issuance), 'school' => $service->school()])->render();

        $this->assertStringContainsString('MARIA LUNA REYES', $html);
        $this->assertStringContainsString('Grade 9', $html);
        $this->assertStringContainsString('School Year 2026-2027', $html);
        $this->assertStringContainsString('Bank requirement', $html);
        $this->assertStringContainsString($issuance->control_no, $html);
    }

    public function test_pdf_routes_stream_pdfs_for_allowed_users_only(): void
    {
        $student = Student::factory()->create();
        $enrollment = $this->gradedGrade4($student, ['MATH4' => 85]);
        $issuance = app(DocumentService::class)->issue(DocumentType::GoodMoral, $student, null, null, null);

        $reportCard = route('documents.report-card', $enrollment);
        $section = route('documents.section-report-cards', ['section' => $enrollment->section_id, 'term' => $enrollment->term_id]);
        $issued = route('documents.issuance', $issuance);

        $this->get($reportCard)->assertRedirect('/admin/login');

        $this->actingAs($this->userWithRole('registrar'));
        foreach ([$reportCard, $section, $issued] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }

        // Teachers print report cards but not transcripts/certificates.
        $this->actingAs($this->userWithRole('teacher'));
        $this->get($reportCard)->assertOk();
        $this->get($issued)->assertForbidden();

        $this->actingAs($this->userWithRole('cashier'));
        $this->get($reportCard)->assertForbidden();
    }

    public function test_issue_buttons_on_student_and_enrollment_pages(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $student = Student::factory()->create();
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G1'));

        Livewire::test(ViewStudent::class, ['record' => $student->getRouteKey()])
            ->callAction(TestAction::make('issue_good_moral'), data: ['purpose' => 'Transfer'])
            ->assertHasNoActionErrors();

        Livewire::test(ViewEnrollment::class, ['record' => $enrollment->getRouteKey()])
            ->callAction(TestAction::make('issue_enrollment_certificate'), data: ['purpose' => 'Passport'])
            ->assertHasNoActionErrors();

        $this->assertSame(
            ['good_moral' => 'Transfer', 'enrollment_certificate' => 'Passport'],
            DocumentIssuance::query()->orderBy('id')->get()->mapWithKeys(fn ($i) => [$i->type->value => $i->purpose])->all(),
        );

        $this->get(DocumentIssuanceResource::getUrl('index'))->assertOk()->assertSee('Transfer');
    }

    public function test_class_list_exports_to_excel(): void
    {
        Excel::fake();
        $this->actingAs($this->userWithRole('registrar'));
        $g1 = $this->level('G1');
        $section = $this->section($g1, 'Sampaguita');
        app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->fullYear, $g1, null, $section);

        Livewire::test(ViewSection::class, ['record' => $section->getRouteKey()])
            ->callAction('exportClassList', data: ['term_id' => $this->fullYear->id])
            ->assertHasNoActionErrors();

        Excel::assertDownloaded('class-list-grade-1-sampaguita-2026-2027-full-year.xlsx',
            fn ($export) => $export->collection()->count() === 1);
    }
}
