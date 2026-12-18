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
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use App\Support\Forms\EmployeePicker;
use Filament\Actions\Testing\TestAction;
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
        $this->expectRefused(fn () => $this->sheets()->submit($this->sheet(), $registrar), 'Still missing: 1st Quarter (1 student(s)), 2nd Quarter (2 student(s))');

        // The class is submitted as a whole, once every quarter of every student is graded: all four sheets at once.
        $this->encode(1, 'q1', 85);
        foreach (['q2', 'q3', 'q4'] as $period) {
            $this->encode(0, $period, 90);
            $this->encode(1, $period, 85);
        }
        $this->sheets()->submit($this->sheet(), $registrar);
        $this->assertSame(array_fill(0, 4, GradeSheetStatus::Submitted), GradeSheet::query()->orderBy('id')->pluck('status')->all());
        app(GradingService::class)->encode($this->enrollments[0]->subjects()->sole(), 'q3', 91, null, 'Recounted'); // still correctable until verified
        $this->assertSame(GradeSheetStatus::Submitted, $this->sheet('q3')->status);

        $this->sheets()->returnToTeacher($this->sheet(), 'Check Abad');
        $this->assertSame([GradeSheetStatus::Returned, 'Check Abad'], [$this->sheet('q4')->status, $this->sheet('q4')->return_reason]);
        app(GradingService::class)->encode($this->enrollments[0]->subjects()->sole(), 'q1', 92, null, 'Corrected');

        $this->sheets()->verify($this->sheet(), $registrar);
        $this->assertSame(array_fill(0, 4, GradeSheetStatus::Verified), GradeSheet::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame($registrar->id, $this->sheet('q4')->verified_by);
        $this->expectRefused(fn () => $this->encode(0, 'q1', 80), 'Grade Modification');

        // Grade Modification changes it with the reason, logged with the old grade.
        $this->sheets()->modify($this->enrollments[0]->subjects()->sole(), 'q1', 93, 'Encoding error', 'Principal', $registrar);
        $log = GradeModificationLog::query()->sole();
        $this->assertSame(['92.00', '93.00', 'Encoding error', 'Principal'], [$log->old_grade, $log->new_grade, $log->reason, $log->approved_by]);
        $this->assertSame('93.00', $this->enrollments[0]->subjects()->sole()->gradeFor('q1')->grade);
    }

    public function test_grade_sheets_are_verified_only_when_every_period_is_graded(): void
    {
        $level = $this->level('COL1');
        $section = $this->section($level, 'BSA-1A');
        $subject = Subject::query()->create(['code' => 'ACC101', 'name' => 'Accounting', 'department' => Department::College, 'units' => 3]);
        $lines = collect(['Bautista', 'Santos'])->map(fn (string $name) => Student::factory()->create(['last_name' => $name])->enrollments()
            ->create(['term_id' => $this->firstSem->id, 'section_id' => $section->id, 'grade_level_id' => $level->id])
            ->subjects()->create(['subject_id' => $subject->id, 'section_id' => $section->id]))->all();
        $grading = app(GradingService::class);
        foreach ($lines as $line) {
            $grading->encode($line, 'prelim', 1.50);
        }
        $prelim = fn () => $this->sheets()->sheetFor($lines[0]->fresh(), 'prelim');

        $this->assertSame(['Midterm' => 2, 'Final' => 2], $this->sheets()->missingPeriodGrades($prelim()));
        $this->expectRefused(fn () => $this->sheets()->verify($prelim(), null), 'Still missing: Midterm (2 student(s)), Final (2 student(s))');
        $this->expectRefused(fn () => $this->sheets()->submit($prelim(), null), 'Still missing: Midterm');

        $grading->encode($lines[0], 'midterm', 1.75);
        $grading->encode($lines[0], 'final', 2.00);
        $grading->encode($lines[1], 'midterm', 1.75);
        $lines[1]->update(['remark' => SubjectRemark::Incomplete]); // INC counts as graded
        $this->assertSame([], $this->sheets()->missingPeriodGrades($prelim()));
        $this->sheets()->verify($prelim(), null);
        $this->assertSame([GradeSheetStatus::Verified, GradeSheetStatus::Verified], [$prelim()->status, $this->sheets()->sheetFor($lines[0]->fresh(), 'final')->status]);

        // Basic Education waits for all four quarters.
        $this->encode(0, 'q1', 90);
        $this->encode(1, 'q1', 85);
        $this->assertSame(['2nd Quarter' => 2, '3rd Quarter' => 2, '4th Quarter' => 2], $this->sheets()->missingPeriodGrades($this->sheet('q1')));
        $this->expectRefused(fn () => $this->sheets()->verify($this->sheet('q1'), null), 'Still missing: 2nd Quarter (2 student(s))');
        foreach (['q2', 'q3', 'q4'] as $period) {
            $this->encode(0, $period, 90);
            $this->encode(1, $period, 85);
        }
        $this->sheets()->verify($this->sheet('q1'), null);
        $this->assertSame(GradeSheetStatus::Verified, $this->sheet('q1')->status);
    }

    public function test_students_see_only_verified_grades_of_released_periods(): void
    {
        foreach (['q1', 'q2', 'q3', 'q4'] as $period) {
            $this->encode(0, $period, 90);
            $this->encode(1, $period, 80);
        }
        $visible = fn () => $this->sheets()->visibleGrades($this->enrollments[0]->fresh())->sole();
        $this->assertSame([[], null], [$visible()['grades'], $visible()['final']]);

        $this->sheets()->verify($this->sheet('q1'), null); // the whole class, every quarter
        $this->assertSame([], $visible()['grades'], 'Verified but not released yet.');

        $this->sheets()->release($this->fullYear, Department::JuniorHigh, 'q1', null);
        $this->assertSame([['q1' => 90.0], null], [$visible()['grades'], $visible()['final']]);

        foreach (['q2', 'q3', 'q4'] as $period) {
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
        $teacher = $this->teacherWithPages('registrar.encode_grades'); // Grade Sheets in Administration (faculty otherwise use the portal)
        $this->assignInstructor($teacher, $this->section, 'ENG7', $this->fullYear);
        [$abad, $cruz] = array_map(fn (Enrollment $e) => $e->subjects()->sole(), $this->enrollments);

        // Grade Sheets: the class's instructor types the period's grades in the roster and presses Save (no submit
        // button). A changed recorded grade asks for the reason.
        $this->actingAs($teacher);
        $save = TestAction::make('saveGrades')->table();
        $gradeSheets = Livewire::test(EncodeGrades::class)
            ->fillForm(['level' => 'basic', 'term_id' => $this->fullYear->id, 'section_id' => $this->section->id])
            ->fillForm(['subject_id' => $abad->subject_id])
            ->assertSet('data.period', 'q1')
            ->assertSee('Once every period of every student is encoded, Save sends the class to the registrar')
            ->assertActionDoesNotExist('submitSheet')
            ->set("grades.{$abad->id}", '90')->set("grades.{$cruz->id}", '85')
            ->callAction($save)
            ->assertNotified('Grades saved');
        $this->assertSame(['90.00', '85.00', GradeSheetStatus::Encoded], [$abad->gradeFor('q1')->grade, $cruz->gradeFor('q1')->grade, $this->sheet()->status]);
        $gradeSheets->set("grades.{$abad->id}", '91')
            ->mountAction($save)->callMountedAction()->assertHasFormErrors(['change_reason' => 'required'])
            ->fillForm(['change_reason' => 'Recounted'])->callMountedAction()->assertNotified('Grades saved');
        $this->assertSame('91.00', $abad->fresh()->gradeFor('q1')->grade);

        // The last period completes the class: Save (confirmed) also submits every quarter for verification.
        foreach (['q2', 'q3'] as $period) {
            $this->encode(0, $period, 90);
            $this->encode(1, $period, 85);
        }
        $gradeSheets->fillForm(['period' => 'q4'])
            ->assertSet("grades.{$abad->id}", '')
            ->set("grades.{$abad->id}", '88')
            ->callAction($save)
            ->assertNotified('Grades saved');
        $this->assertSame(GradeSheetStatus::Encoded, $this->sheet('q4')->status, 'Cruz has no 4th Quarter grade yet.');
        $gradeSheets->set("grades.{$cruz->id}", '86')
            ->callAction($save)
            ->assertNotified('Grades saved and submitted for verification')
            ->assertActionVisible($save) // still correctable until the registrar verifies it
            ->assertSee('Submitted for verification');
        $this->assertSame(array_fill(0, 4, GradeSheetStatus::Submitted), GradeSheet::query()->orderBy('id')->pluck('status')->all());
        $gradeSheets->set("grades.{$cruz->id}", '87')
            ->mountAction($save)->fillForm(['change_reason' => 'Late project'])->callMountedAction()
            ->assertNotified('Grades saved');
        $this->assertSame(['87.00', GradeSheetStatus::Submitted], [$cruz->fresh()->gradeFor('q4')->grade, $this->sheet('q4')->status]);

        $this->actingAs($this->userWithRole('registrar'));
        foreach ([GradingSystem::class, GradeSheetsFinalReport::class, GradeReleasing::class, GradeCertification::class, GradeSheetsVerification::class, GradeModification::class, ConvertIncToFailed::class] as $page) {
            Livewire::test($page)->assertOk();
        }

        // Verification, per employee: Term and Employee ID load the instructor's class (their only one is chosen),
        // with every period's grades. The class is verified as a whole; remove the verification, verify again.
        $employee = $teacher->employee()->sole();
        $verification = Livewire::test(GradeSheetsVerification::class)
            ->fillForm(['term_id' => $this->fullYear->id, 'employee_id' => $employee->id])
            ->assertSet('instructorId', $employee->id)
            ->assertSet('data.section_id', $this->section->id)
            ->assertSeeInOrder(['Instructor', $employee->full_name, 'Subject Title', 'Room Number', 'List of students with grade encoded', 'For verification',
                'SL. #', 'Student ID', 'Student Name', 'Course', 'Year', 'Credit Earned', '1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter',
                'Final Grade', 'Remarks', 'ABAD'])
            ->assertSee('CRUZ') // rows are ordered by sex (random in the factory), then name
            ->assertCanSeeTableRecords($this->sheets()->lines($this->sheet()))
            ->assertActionDoesNotExist(TestAction::make('return')->table()) // no Return to teacher
            ->assertActionHidden(TestAction::make('removeVerification')->table())
            ->callAction(TestAction::make('verify')->table())
            ->assertNotified('Grade sheet verified');
        $this->assertSame(array_fill(0, 4, GradeSheetStatus::Verified), GradeSheet::query()->orderBy('id')->pluck('status')->all());
        $verification->callAction(TestAction::make('removeVerification')->table())->assertNotified('Verification removed');
        $this->assertSame([GradeSheetStatus::Submitted, null], [$this->sheet('q4')->status, $this->sheet('q4')->verified_at]);
        $verification->callAction(TestAction::make('verify')->table());
        $this->assertSame(GradeSheetStatus::Verified, $this->sheet()->status);

        // Once verified, the teacher can no longer change the grades on Grade Sheets.
        $registrarUser = auth()->user();
        $this->actingAs($teacher);
        Livewire::test(EncodeGrades::class)
            ->fillForm(['level' => 'basic', 'term_id' => $this->fullYear->id, 'section_id' => $this->section->id])
            ->fillForm(['subject_id' => $abad->subject_id])
            ->assertActionHidden($save)
            ->assertSee('Verified by the registrar')
            ->assertDontSeeHtml('wire:model="grades.');
        $this->actingAs($registrarUser);

        // An employee without classes in the term isn't loaded.
        $other = $this->userWithRole('teacher');
        $this->assignInstructor($other, $this->section, 'ENG7', $this->firstSem);
        Livewire::test(GradeSheetsVerification::class)
            ->fillForm(['term_id' => $this->fullYear->id, 'employee_id' => $other->employee()->sole()->id])
            ->assertSet('instructorId', null)
            ->assertNotified("{$other->employee()->sole()->full_name} handles no classes in that term");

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
        // Approved by: searched among active employees (ID or name), kept as "<name> (<position>)".
        $approver = EmployeePicker::signatory($employee);
        $this->assertSame([$approver => "{$employee->employee_no} - {$approver}"], EmployeePicker::search((string) $employee->employee_no));
        Livewire::test(GradeModification::class)
            ->call('proceed')
            ->assertSet('enrollmentId', null)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->firstSem->id]) // not enrolled that semester
            ->assertSet('enrollmentId', null)
            ->fillForm(['term_id' => $this->fullYear->id])
            ->assertSet('enrollmentId', $this->enrollments[1]->id)
            ->assertSeeInOrder(['Message set for this user', '1. * SUBMITTED 1.) Original PSA', 'Student name', mb_strtoupper($student->last_name),
                'Course', 'Major', 'Year', 'Grades for', 'Subject Code', 'Subject Name', 'Credit Earned', 'Instructor',
                '1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter', 'Final Grade', 'Remarks', 'ENG7']) // ("/" is escaped after a call)
            // Edit changes any of the subject's period grades at once; unchanged ones aren't logged.
            ->mountTableAction('edit', $line)
            ->assertTableActionDataSet(['grades' => ['q1' => '85', 'q2' => '85', 'q3' => '85', 'q4' => '87']])
            ->setTableActionData(['grades' => ['q1' => '88', 'q2' => '85', 'q3' => '86', 'q4' => '87'], 'reason' => 'Recomputed', 'approved_by' => $approver])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertNotified('Grades modified')
            ->assertSee('Recomputed');
        $line->refresh();
        $this->assertSame(['88.00', '85.00', '86.00', '87.00'], array_map(fn (string $p) => $line->gradeFor($p)->grade, ['q1', 'q2', 'q3', 'q4']));
        $this->assertSame(['q1', 'q3'], GradeModificationLog::query()->orderBy('period')->pluck('period')->all());
        $this->assertSame([$approver], GradeModificationLog::query()->distinct()->pluck('approved_by')->all());
    }

    public function test_only_the_assigned_instructor_encodes_and_sees_the_class(): void
    {
        $other = $this->section($this->level('G7'), 'Mabini');
        $student = Student::factory()->create();
        app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G7'), null, $other);
        $mine = $this->teacherWithPages('registrar.encode_grades', 'registrar.grade_sheets_final_report');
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
                'Instructor', $mine->employee->full_name, 'Room Number', 'Student grade roster', 'Save', 'Student ID', 'Credit Earned', '1st Quarter'])
            ->set("grades.{$line->id}", '88')
            ->callAction(TestAction::make('saveGrades')->table())
            ->assertNotified('Grades saved');
        $this->assertSame('88.00', $line->fresh('grades')->gradeFor('q1')->grade);
        $this->get(route('documents.final-grade-sheet', [$this->fullYear, $this->section, $line->subject_id]))->assertOk();
        Livewire::test(GradeSheetsFinalReport::class)
            ->fillForm(['term_id' => $this->fullYear->id, 'section_id' => $this->section->id, 'subject_id' => $line->subject_id])
            ->assertSeeInOrder(['Class selection', 'Section Handled', 'Instructor', 'Class roster', 'Student ID', 'Final grade', $this->enrollments[0]->student->student_no, '88'])
            ->assertActionVisible('print');
        $this->get(route('documents.final-grade-sheet', [$this->fullYear, $other, $line->subject_id]))->assertForbidden();

        // Another teacher, and the registrar, have no classes here: Section and Subject Handled list only one's own
        // classes (the registrar checks them on Grade Sheets Verification). Opened anyway, the class is view-only.
        $this->actingAs($this->teacherWithPages('registrar.encode_grades'));
        $this->assertSame([], $sectionsOf(Livewire::test(EncodeGrades::class)->fillForm(['level' => 'basic'])));

        $this->actingAs($this->userWithRole('registrar'));
        $page = Livewire::test(EncodeGrades::class)->fillForm(['level' => 'basic']);
        $this->assertSame([], $sectionsOf($page));
        $page->fillForm(['section_id' => $this->section->id, 'subject_id' => $line->subject_id, 'period' => 'q1'])
            ->assertSee('View only')
            ->assertActionHidden(TestAction::make('saveGrades')->table())
            ->assertDontSeeHtml('wire:model="grades.');
        $this->assertSame('88.00', $line->fresh('grades')->gradeFor('q1')->grade);
    }

    public function test_teachers_encode_and_submit_but_do_not_verify(): void
    {
        // Given the grade pages in Administration, a teacher still can't verify, release or modify (role permissions).
        $this->actingAs($this->teacherWithPages('registrar.encode_grades', 'registrar.grade_sheets_final_report', 'registrar.grade_sheets_verification',
            'registrar.grade_releasing', 'registrar.grade_modification', 'registrar.convert_inc'));

        $this->assertTrue(EncodeGrades::canAccess());
        $this->assertTrue(GradeSheetsFinalReport::canAccess());
        foreach ([GradeSheetsVerification::class, GradeReleasing::class, GradeModification::class, ConvertIncToFailed::class] as $page) {
            $this->assertFalse($page::canAccess(), $page);
        }
    }
}
