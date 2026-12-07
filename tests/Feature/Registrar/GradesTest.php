<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Pages\Grades\ConvertIncToFailed;
use App\Modules\Registrar\Filament\Pages\Grades\GradeCertification;
use App\Modules\Registrar\Filament\Pages\Grades\GradeModification;
use App\Modules\Registrar\Filament\Pages\Grades\GradeReleasing;
use App\Modules\Registrar\Filament\Pages\Grades\GradeSheetsFinalReport;
use App\Modules\Registrar\Filament\Pages\Grades\GradeSheetsVerification;
use App\Modules\Registrar\Filament\Pages\Grades\GradingSystem;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeModification as GradeModificationLog;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Registrar > Grades: grade sheets verified before students see them, releasing, modification, INC conversion. */
class GradesTest extends RegistrarTestCase
{
    private Section $section;

    /** @var array<int, Enrollment> */
    private array $enrollments;

    protected function setUp(): void
    {
        parent::setUp();
        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, ['ENG7']);
        $this->section = $this->section($g7, 'Rizal');
        $this->enrollments = collect(['Abad', 'Cruz'])->map(fn (string $name) => app(EnrollmentService::class)
            ->enroll(Student::factory()->create(['last_name' => $name]), $this->fullYear, $g7, null, $this->section))->all();
    }

    private function sheets(): GradeSheetService
    {
        return app(GradeSheetService::class);
    }

    private function encode(int $student, string $period, float $grade): void
    {
        app(GradingService::class)->encode($this->enrollments[$student]->subjects()->sole(), $period, $grade);
    }

    private function sheet(string $period = 'q1'): GradeSheet
    {
        return GradeSheet::query()->where('period', $period)->sole();
    }

    private function expectRefused(callable $call, string $message): void
    {
        try {
            $call();
            $this->fail("Expected: {$message}");
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, collect($e->errors())->flatten()->first());
        }
    }

    public function test_a_grade_sheet_is_submitted_verified_or_returned_and_then_locked(): void
    {
        $registrar = $this->userWithRole('registrar');
        $this->encode(0, 'q1', 90);
        $this->assertSame(GradeSheetStatus::Encoded, $this->sheet()->status);
        $this->expectRefused(fn () => $this->sheets()->submit($this->sheet(), $registrar), '1 of 2 student(s) have no grade');

        $this->encode(1, 'q1', 85);
        $this->sheets()->submit($this->sheet(), $registrar);
        $this->assertSame(GradeSheetStatus::Submitted, $this->sheet()->status);
        $this->expectRefused(fn () => $this->encode(0, 'q1', 91), 'the registrar has to return it');

        $this->sheets()->returnToTeacher($this->sheet(), 'Check Abad');
        $this->assertSame([GradeSheetStatus::Returned, 'Check Abad'], [$this->sheet()->status, $this->sheet()->return_reason]);
        app(GradingService::class)->encode($this->enrollments[0]->subjects()->sole(), 'q1', 92, null, 'Corrected');

        $this->sheets()->verify($this->sheet(), $registrar);
        $this->assertSame(GradeSheetStatus::Verified, $this->sheet()->status);
        $this->assertSame($registrar->id, $this->sheet()->verified_by);
        $this->expectRefused(fn () => $this->encode(0, 'q1', 80), 'Grade Modification');

        // Grade Modification changes it with the reason, logged with the old grade.
        $this->sheets()->modify($this->enrollments[0]->subjects()->sole(), 'q1', 93, 'Encoding error', 'Principal', $registrar);
        $log = GradeModificationLog::query()->sole();
        $this->assertSame(['92.00', '93.00', 'Encoding error', 'Principal'], [$log->old_grade, $log->new_grade, $log->reason, $log->approved_by]);
        $this->assertSame('93.00', $this->enrollments[0]->subjects()->sole()->grades()->sole()->grade);
    }

    public function test_students_see_only_verified_grades_of_released_periods(): void
    {
        foreach (['q1', 'q2', 'q3', 'q4'] as $period) {
            $this->encode(0, $period, 90);
            $this->encode(1, $period, 80);
        }
        $visible = fn () => $this->sheets()->visibleGrades($this->enrollments[0]->fresh())->sole();
        $this->assertSame([[], null], [$visible()['grades'], $visible()['final']]);

        $this->sheets()->verify($this->sheet('q1'), null);
        $this->assertSame([], $visible()['grades'], 'Verified but not released yet.');

        $this->sheets()->release($this->fullYear, Department::JuniorHigh, 'q1', null);
        $this->assertSame([['q1' => 90.0], null], [$visible()['grades'], $visible()['final']]);

        foreach (['q2', 'q3', 'q4'] as $period) {
            $this->sheets()->verify($this->sheet($period), null);
            $this->sheets()->release($this->fullYear, Department::JuniorHigh, $period, null);
        }
        $this->assertSame([90.0, SubjectRemark::Passed], [$visible()['final'], $visible()['remark']]);

        $this->sheets()->withdrawRelease($this->fullYear, Department::JuniorHigh, 'q4');
        $this->assertSame([['q1' => 90.0, 'q2' => 90.0, 'q3' => 90.0], null], [$visible()['grades'], $visible()['final']]);
    }

    public function test_overdue_inc_becomes_a_failing_grade(): void
    {
        $line = $this->enrollments[0]->subjects()->sole();
        app(GradingService::class)->markIncomplete($line);
        $this->fullYear->update(['ends_on' => '2027-04-30']);

        $this->assertCount(0, $this->sheets()->overdueIncompletes(now()->setDate(2028, 4, 1))->get(), 'Within 12 months.');
        $this->assertCount(1, $this->sheets()->overdueIncompletes(now()->setDate(2028, 5, 1))->get());

        $this->sheets()->convertIncomplete($line->fresh(), 'Not completed', null);
        $this->assertSame([SubjectRemark::Failed, '60.00'], [$line->fresh()->remark, $line->fresh()->final_grade]);
        $this->assertSame([GradeModificationLog::FINAL, 'Not completed'], [GradeModificationLog::query()->sole()->period, GradeModificationLog::query()->sole()->reason]);
    }

    public function test_grades_pages(): void
    {
        $this->encode(0, 'q1', 90);
        $this->encode(1, 'q1', 85);
        $teacher = $this->userWithRole('teacher');
        $this->assignInstructor($teacher, $this->section, 'ENG7', $this->fullYear);

        // Grade Sheets: the class's instructor submits it for verification.
        $this->actingAs($teacher);
        Livewire::test(EncodeGrades::class)
            ->fillForm(['level' => 'basic', 'term_id' => $this->fullYear->id, 'section_id' => $this->section->id])
            ->fillForm(['subject_id' => $this->sheet()->subject_id, 'period' => 'q1'])
            ->assertSee('Encoded: submit it for verification')
            ->callAction('submitSheet');
        $this->assertSame(GradeSheetStatus::Submitted, $this->sheet()->status);

        $this->actingAs($this->userWithRole('registrar'));
        foreach ([GradingSystem::class, GradeSheetsFinalReport::class, GradeReleasing::class, GradeCertification::class, GradeSheetsVerification::class, GradeModification::class, ConvertIncToFailed::class] as $page) {
            Livewire::test($page)->assertOk();
        }

        // Verification lists it and verifies it.
        Livewire::test(GradeSheetsVerification::class)
            ->assertCanSeeTableRecords([$this->sheet()])
            ->callTableAction('verify', $this->sheet());
        $this->assertSame(GradeSheetStatus::Verified, $this->sheet()->status);

        Livewire::test(GradeReleasing::class)
            ->fillForm(['term_id' => $this->fullYear->id, 'department' => Department::JuniorHigh->value])
            ->assertSee('1 of 1')
            ->callAction('release', arguments: ['period' => 'q1']);
        $this->assertTrue($this->sheets()->isReleased($this->fullYear, Department::JuniorHigh, 'q1'));

        $this->get(route('documents.final-grade-sheet', [$this->fullYear, $this->section, $this->sheet()->subject_id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        Livewire::test(GradeCertification::class)
            ->fillForm(['student_id' => $this->enrollments[0]->student_id])
            ->fillForm(['enrollment_id' => $this->enrollments[0]->id])
            ->assertSee('ENG7')
            ->callAction('issue_grade_certification', data: ['purpose' => 'Scholarship']);
        $issuance = DocumentIssuance::query()->sole();
        $this->assertSame(DocumentType::GradeCertification, $issuance->type);
        $this->get(route('documents.issuance', $issuance))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Grade Modification: search the student, School Year / Term (picking them loads the grades), then Edit on the
        // subject's row.
        $student = $this->enrollments[1]->student;
        $student->forceFill(['entry_remarks' => '* SUBMITTED 1.) Original PSA (10/12/2026)'])->save();
        $line = $this->enrollments[1]->subjects()->sole();
        Livewire::test(GradeModification::class)
            ->call('proceed')
            ->assertSet('enrollmentId', null)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->firstSem->id]) // not enrolled that semester
            ->assertSet('enrollmentId', null)
            ->fillForm(['term_id' => $this->fullYear->id])
            ->assertSet('enrollmentId', $this->enrollments[1]->id)
            ->assertSet('data.period', 'q4') // starts on the last grading period (Finals)
            ->assertSeeInOrder(['Message set for this user', '1. * SUBMITTED 1.) Original PSA', 'Student name', mb_strtoupper($student->last_name),
                'Course', 'Major', 'Year', 'Grades for', 'Subject Code', 'Subject Name', 'Credit Earned', 'Instructor', 'Grade', 'Remarks', 'ENG7']) // ("/" is escaped after a call)
            ->fillForm(['period' => 'q1'])
            ->callTableAction('edit', $line, data: ['grade' => 88, 'reason' => 'Recomputed', 'approved_by' => 'Principal'])
            ->assertHasNoTableActionErrors()
            ->assertSee('Recomputed');
        $this->assertSame('88.00', $line->grades()->sole()->grade);
    }

    public function test_only_the_assigned_instructor_encodes_and_sees_the_class(): void
    {
        $other = $this->section($this->level('G7'), 'Mabini');
        $student = Student::factory()->create();
        app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G7'), null, $other);
        $mine = $this->userWithRole('teacher');
        $this->assignInstructor($mine, $this->section, 'ENG7', $this->fullYear);
        $line = $this->enrollments[0]->subjects()->sole();
        $sectionsOf = fn ($page) => (fn () => $this->sectionOptions((string) $this->data['term_id'], 'basic'))->call($page->instance())->keys()->all();

        // A teacher sees only the classes assigned to them, and encodes them.
        $this->actingAs($mine);
        $page = Livewire::test(EncodeGrades::class)->fillForm(['level' => 'basic']);
        $this->assertSame([$this->section->id], $sectionsOf($page));
        $page->fillForm(['section_id' => $this->section->id, 'subject_id' => $line->subject_id, 'period' => 'q1'])
            // Laid out like the faculty portal's grade sheet: class panel, then the student grade roster.
            ->assertSeeInOrder(['Class and grading period', 'Encode grades for', 'School Year', 'Semester', 'Section Handled', 'Subject Handled', 'Grades for',
                'Instructor', $mine->employee->full_name, 'Room Number', 'Student grade roster', 'Student ID', 'Credit Earned', 'Enter grade'])
            ->callTableAction('encodeGrade', $line, data: ['grade' => 88])
            ->assertHasNoTableActionErrors();
        $this->assertSame('88.00', $line->fresh('grades')->gradeFor('q1')->grade);
        $this->get(route('documents.final-grade-sheet', [$this->fullYear, $this->section, $line->subject_id]))->assertOk();
        Livewire::test(GradeSheetsFinalReport::class)
            ->fillForm(['term_id' => $this->fullYear->id, 'section_id' => $this->section->id, 'subject_id' => $line->subject_id])
            ->assertSeeInOrder(['Class selection', 'Section Handled', 'Instructor', 'Class roster', 'Student ID', 'Final grade', $this->enrollments[0]->student->student_no, '88'])
            ->assertActionVisible('print');
        $this->get(route('documents.final-grade-sheet', [$this->fullYear, $other, $line->subject_id]))->assertForbidden();

        // Another teacher, and the registrar, have no classes here: Section and Subject Handled list only one's own
        // classes (the registrar checks them on Grade Sheets Verification). Opened anyway, the class is view-only.
        $this->actingAs($this->userWithRole('teacher'));
        $this->assertSame([], $sectionsOf(Livewire::test(EncodeGrades::class)->fillForm(['level' => 'basic'])));

        $this->actingAs($this->userWithRole('registrar'));
        $page = Livewire::test(EncodeGrades::class)->fillForm(['level' => 'basic']);
        $this->assertSame([], $sectionsOf($page));
        $page->fillForm(['section_id' => $this->section->id, 'subject_id' => $line->subject_id, 'period' => 'q1'])
            ->assertSee('View only')
            ->assertActionHidden('submitSheet')
            ->assertTableActionHidden('encodeGrade', $line);
        $this->assertSame('88.00', $line->fresh('grades')->gradeFor('q1')->grade);
    }

    public function test_teachers_encode_and_submit_but_do_not_verify(): void
    {
        $this->actingAs($this->userWithRole('teacher'));

        $this->assertTrue(EncodeGrades::canAccess());
        $this->assertTrue(GradeSheetsFinalReport::canAccess());
        foreach ([GradeSheetsVerification::class, GradeReleasing::class, GradeModification::class, ConvertIncToFailed::class] as $page) {
            $this->assertFalse($page::canAccess(), $page);
        }
    }
}
