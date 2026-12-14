<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Admission\AdmissionRequirementsReport;
use App\Modules\Registrar\Filament\Pages\Admission\CopyRequirements;
use App\Modules\Registrar\Filament\Pages\Admission\StudentAdmission;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\CandidatesRecords;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\CandidatesTranscripts;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ChedEnrolmentBilling;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ConfirmEnrollment;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\GradeEncodingStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\MessageSystem;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\MultipleRemarksEncoding;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\OfficialTranscripts;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\PromotionalReport;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ResidencyStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\SchoolsAccredited;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\SecondCourseInfo;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\StudentsInfo;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\StudentsPerGradeStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\TesdaReports;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\TopStudents;
use App\Modules\Registrar\Models\AccreditedSchool;
use App\Modules\Registrar\Models\AdmissionRequirement;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\RegistrarMessage;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\TranscriptRemark;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\EntranceDataService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentRecordChange;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** The remaining Registrar menu pages: single pages, Subject Accreditation, TOR Encoding, ID Validation, Reports, Admission. */
class RegistrarMenuPagesTest extends RegistrarTestCase
{
    private Program $program;

    private Curriculum $curriculum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->program = $this->program('BSIT', Department::College);
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101', 'IT102'], $this->program);
    }

    /** Enroll a student in the current semester and give both subjects final grades (College scale). */
    private function graded(string $lastName, float $it101, float $it102, array $attributes = []): Enrollment
    {
        $student = Student::factory()->create(['last_name' => $lastName, 'first_name' => 'Ana', 'middle_name' => null, 'suffix' => null,
            'curriculum_id' => $this->curriculum->id, 'program_id' => $this->program->id, ...$attributes]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $this->program);
        foreach ($enrollment->subjects()->with('subject')->get() as $line) {
            foreach (['prelim', 'midterm', 'final'] as $period) {
                app(GradingService::class)->encode($line->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $period,
                    $this->collegePercent($line->subject->code === 'IT101' ? $it101 : $it102));
            }
        }

        return $enrollment->fresh();
    }

    public function test_every_new_registrar_page_opens(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $this->graded('Cruz', 1.50, 2.00);

        foreach ([SecondCourseInfo::class, ResidencyStatus::class, TopStudents::class, SchoolsAccredited::class, MultipleRemarksEncoding::class,
            ConfirmEnrollment::class, MessageSystem::class, ChedEnrolmentBilling::class, TesdaReports::class, PromotionalReport::class,
            CandidatesRecords::class, CandidatesTranscripts::class, OfficialTranscripts::class, StudentsPerGradeStatus::class,
            GradeEncodingStatus::class, StudentsInfo::class, StudentAdmission::class, CopyRequirements::class, AdmissionRequirementsReport::class] as $page) {
            $this->get($page::getUrl())->assertOk();
            Livewire::test($page)->assertOk();
        }
    }

    public function test_top_students_ranks_by_gwa_and_skips_failing_students(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $second = $this->graded('Second', 1.75, 2.00);
        $first = $this->graded('First', 1.25, 1.50);
        $failing = $this->graded('Failing', 1.00, 5.00);

        Livewire::test(TopStudents::class)
            ->assertCanSeeTableRecords([$first, $second], inOrder: true)
            ->assertCanNotSeeTableRecords([$failing])
            ->assertSeeInOrder(['First', '1.38', 'Second', '1.88']);

        Livewire::test(StudentsPerGradeStatus::class)
            ->filterTable('grade_status', 'failed')
            ->assertCanSeeTableRecords([$failing])
            ->assertCanNotSeeTableRecords([$first, $second]);

        Livewire::test(PromotionalReport::class)->assertSee(['IT101', 'IT102', '5.00']);
        Livewire::test(GradeEncodingStatus::class)->assertOk();
    }

    public function test_confirm_enrollment_and_registrar_records(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $enrollment = $this->graded('Cruz', 1.50, 2.00, ['entry_status' => EntryStatus::SecondCourser, 'previous_course' => 'BSED']);
        $other = $this->graded('Dela', 2.00, 2.00);

        // ID validation: confirm one, then the rest at once.
        Livewire::test(ConfirmEnrollment::class)
            ->callAction(TestAction::make('confirm')->table($enrollment))
            ->assertNotified('Enrollment confirmed')
            ->callTableBulkAction('confirmSelected', [$enrollment, $other])
            ->assertNotified('1 enrollment(s) confirmed');
        $this->assertNotNull($enrollment->fresh()->id_validated_at);
        $this->assertNotNull($other->fresh()->id_validated_at);

        // TOR remarks for several students, then one added line.
        Livewire::test(MultipleRemarksEncoding::class)
            ->callTableBulkAction('setRemarks', [$enrollment->student, $other->student], ['remarks' => 'Copy for evaluation', 'mode' => 'replace'])
            ->callAction(TestAction::make('edit')->table($other->student), ['remarks' => 'Graduated with the degree of BSIT']);
        $this->assertSame('Copy for evaluation', TranscriptRemark::query()->where('student_id', $enrollment->student_id)->value('remarks'));
        $this->assertSame('Graduated with the degree of BSIT', TranscriptRemark::query()->where('student_id', $other->student_id)->value('remarks'));

        // Official TOR: issued and numbered.
        Livewire::test(OfficialTranscripts::class)
            ->callAction(TestAction::make('issueTor')->table($enrollment->student), ['purpose' => 'Employment'])
            ->assertHasNoActionErrors();
        $this->assertSame(1, DocumentIssuance::query()->where('type', DocumentType::Transcript->value)->where('student_id', $enrollment->student_id)->count());

        // Second course: first course details are school record, so the change is logged.
        Livewire::test(SecondCourseInfo::class)
            ->assertCanSeeTableRecords([$enrollment->student])
            ->assertCanNotSeeTableRecords([$other->student])
            ->callAction(TestAction::make('edit')->table($enrollment->student), ['previous_course' => 'BSED Major in English', 'last_school' => 'Rizal College',
                'reason' => 'Per transcript received'])
            ->assertNotified('First course saved');
        $this->assertSame('BSED Major in English', $enrollment->student->fresh()->previous_course);
        $this->assertSame(1, StudentRecordChange::query()->count());

        // Residency Status: every subject taken in this school, whatever the remark (an INC earns no credit).
        $student = $enrollment->student->fresh();
        $enrollment->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'IT102'))->update(['final_grade' => null, 'remark' => 'incomplete']);
        app(EntranceDataService::class)->saveDocuments($student, ['Original PSA'], '2026-10-12');
        $ungraded = $this->graded('Ungraded', 2.00, 2.00, ['program_id' => $this->program->id]);
        $ungraded->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'IT101'))->update(['final_grade' => null, 'remark' => null]);
        Livewire::test(ResidencyStatus::class, ['studentId' => $ungraded->student_id])
            ->assertSeeInOrder(['TOR ENTRIES FROM CURRENT SCHOOL', 'IT102'])->assertDontSee('IT101');
        Livewire::test(ResidencyStatus::class, ['studentId' => $student->id])
            ->assertSeeInOrder(['Message set for this user', 'Submitted: Original PSA (10/12/2026)', 'Course/Major', 'Total units required for this course',
                'Total Credit Earned', '3.0', 'GWA', '1.50', 'UNDERGRADUATE', 'BSIT', 'TOR ENTRIES FROM CURRENT SCHOOL', 'IT101', '3', '1.5', 'Passed',
                'IT102', '0', 'inc', 'INC', 'Total units completed for this semester', '3.0'])
            ->fillForm(['hide_units' => true, 'hide_gwa' => true], 'form')
            ->assertDontSee(['Total Credit Earned', 'Total units completed for this semester', 'GWA :']);
        $this->get(route('documents.residency-status', ['student' => $student->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_messages_schools_and_admission_requirements(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $student = Student::factory()->create(['program_id' => $this->program->id, 'curriculum_id' => $this->curriculum->id,
            'entry_term_id' => $this->firstSem->id, 'grade_level_id' => $this->level('COL1')->id]);

        // Message System: a message for one student, shown on the pages it targets while it is valid.
        // User ID searches students (or employees) by ID or name.
        $search = new \ReflectionMethod(MessageSystem::class, 'people');
        $this->assertSame([$student->student_no => "{$student->student_no} - {$student->last_name}, {$student->first_name}"],
            $search->invoke(null, 'student', $student->last_name));
        $this->assertSame([], $search->invoke(null, 'employee', $student->last_name));
        $other = Student::factory()->create();
        Livewire::test(MessageSystem::class)
            ->fillForm(['user_type' => 'student', 'user_no' => 'NOPE-1', 'starts_on' => '2026-12-01', 'body' => 'x', 'targets' => ['on_logon']], 'form')
            ->call('add')
            ->assertHasErrors(['data.user_no']);
        Livewire::test(MessageSystem::class)
            ->fillForm(['user_type' => 'student', 'user_no' => $student->student_no, 'starts_on' => '2026-12-01',
                'body' => 'Please submit your Form 137.', 'targets' => ['on_logon', 'residency_status']], 'form')
            ->call('add')
            ->assertNotified('Message added');
        RegistrarMessage::query()->create(['student_id' => $student->id, 'body' => 'Old notice', 'starts_on' => '2026-01-01', 'ends_on' => '2026-02-01',
            'targets' => ['on_logon'], 'is_active' => true]);
        $this->assertSame(['Please submit your Form 137.'], RegistrarMessage::query()->forStudent($student, 'residency_status')->get()->map->text()->all());
        $this->assertSame([], RegistrarMessage::query()->forStudent($student, 'course_evaluation')->pluck('body')->all());
        $this->assertSame([], RegistrarMessage::query()->forStudent($other, 'on_logon')->pluck('body')->all());

        $student->refresh()->load('program');
        $label = mb_strtoupper("{$student->student_no}({$student->last_name}, {$student->first_name}");
        Livewire::test(MessageSystem::class)
            ->assertSeeInOrder([$label, 'BSIT', 'Please submit your Form 137.', '12/1/2026 to -', 'On Logon', 'Residency Status'])
            ->assertDontSee('Old notice')
            ->filterTable('validity', ['include_invalid' => false, 'only_invalid' => true])
            ->assertSee('Old notice')
            ->assertDontSee('Please submit your Form 137.');
        Livewire::test(MessageSystem::class)->callAction(TestAction::make('deleteInvalid')->table())->assertNotified('1 invalid message(s) deleted');
        $this->assertSame(1, RegistrarMessage::query()->count());

        Livewire::test(SchoolsAccredited::class)
            ->callAction(TestAction::make('create')->table(), ['name' => 'Rizal Technological College', 'school_type' => 'college', 'is_active' => true])
            ->assertHasNoActionErrors();
        $this->assertSame(1, AccreditedSchool::query()->count());
        $this->assertContains('Rizal Technological College', app(EntranceDataService::class)->schoolNames());

        // Requirements for every school year copied to the next one.
        AdmissionRequirement::create(['name' => 'Form 138', 'sort' => 1]);
        AdmissionRequirement::create(['name' => 'PSA Birth Certificate', 'department' => Department::College, 'sort' => 2]);
        $next = SchoolYear::query()->create(['name' => '2027-2028', 'starts_on' => '2027-06-15', 'ends_on' => '2028-04-30']);
        Livewire::test(CopyRequirements::class)
            ->fillForm(['from_school_year_id' => null, 'to_school_year_id' => $next->id], 'form')
            ->call('copy')
            ->assertNotified('2 requirement(s) copied');
        Livewire::test(CopyRequirements::class)
            ->fillForm(['from_school_year_id' => null, 'to_school_year_id' => $next->id], 'form')
            ->call('copy')
            ->assertNotified('0 requirement(s) copied');
        $this->assertSame(2, AdmissionRequirement::query()->where('school_year_id', $next->id)->count());

        // Student admission: documents presented; the report shows what is lacking.
        Livewire::test(AdmissionRequirementsReport::class)
            ->assertCanSeeTableRecords([$student])
            ->assertSee(['0 of 2', 'Form 138', 'PSA Birth Certificate']);
        Livewire::test(StudentAdmission::class)
            ->callAction(TestAction::make('documents')->table($student), ['documents' => ['Form 138'], 'admission_date' => '2026-06-10'])
            ->assertNotified('Admission documents saved');
        $this->assertSame(['Form 138'], $student->entranceData()->first()->documents_presented);
        $this->assertSame(['Submitted: Form 138 (6/10/2026)'], RegistrarMessage::query()->forStudent($student, 'on_logon')->where('source', 'admission_documents')->pluck('body')->all());
        Livewire::test(AdmissionRequirementsReport::class)->assertSee('1 of 2');
    }
}
