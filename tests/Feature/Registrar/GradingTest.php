<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Grade;
use App\Modules\Registrar\Models\GradingSetup;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class GradingTest extends RegistrarTestCase
{
    private function grading(): GradingService
    {
        return app(GradingService::class);
    }

    private function basicEdSubject(): EnrollmentSubject
    {
        $g4 = $this->level('G4');
        $this->curriculum($g4, TermType::FullYear, ['MATH4']);
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->fullYear, $g4);

        return $enrollment->subjects()->sole();
    }

    private function collegeSubject(): EnrollmentSubject
    {
        $col = $this->level('COL1');
        $bsed = $this->program('BSEd', Department::College);
        $this->curriculum($col, TermType::FirstSemester, ['GE1'], $bsed);
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $col, $bsed);

        return $enrollment->subjects()->sole();
    }

    public function test_basic_ed_final_is_rounded_average_of_four_quarters(): void
    {
        $subject = $this->basicEdSubject();

        foreach (['q1' => 80, 'q2' => 85, 'q3' => 88] as $period => $grade) {
            $this->grading()->encode($subject, $period, $grade);
        }
        $this->assertNull($subject->fresh()->final_grade, 'No final until every quarter is graded');

        $this->grading()->encode($subject, 'q4', 90);

        $subject->refresh();
        $this->assertSame('86.00', $subject->final_grade); // (80+85+88+90)/4 = 85.75
        $this->assertSame(SubjectRemark::Passed, $subject->remark);
        $this->assertSame('Very Satisfactory', $this->grading()->descriptor(86));
    }

    public function test_basic_ed_below_75_fails(): void
    {
        $subject = $this->basicEdSubject();
        foreach (['q1' => 70, 'q2' => 72, 'q3' => 74, 'q4' => 75] as $period => $grade) {
            $this->grading()->encode($subject, $period, $grade);
        }

        $this->assertSame(SubjectRemark::Failed, $subject->fresh()->remark);
    }

    /** This school year's college instructors type the grade (1.00-5.00) instead of a percentage. */
    private function collegeEntersPoints(): void
    {
        GradingSetup::query()->create(['school_year_id' => $this->year->id, 'department' => Department::College, 'entry' => GradingSetup::ENTRY_POINTS, 'lowest' => 60,
            'periods' => [['key' => 'prelim', 'label' => 'Prelim', 'weight' => 1], ['key' => 'midterm', 'label' => 'Midterm', 'weight' => 1], ['key' => 'final', 'label' => 'Final', 'weight' => 1]]]);
    }

    public function test_college_final_snaps_to_point_scale(): void
    {
        $this->collegeEntersPoints();
        $subject = $this->collegeSubject();
        $this->grading()->encode($subject, 'prelim', 1.75);
        $this->grading()->encode($subject, 'midterm', 2.00);
        $this->grading()->encode($subject, 'final', 1.50);

        $subject->refresh();
        $this->assertSame('1.75', $subject->final_grade); // avg 1.75
        $this->assertSame(SubjectRemark::Passed, $subject->remark);
    }

    public function test_college_average_worse_than_3_is_5_failed(): void
    {
        $this->collegeEntersPoints();
        $subject = $this->collegeSubject();
        $this->grading()->encode($subject, 'prelim', 3.00);
        $this->grading()->encode($subject, 'midterm', 3.00);
        $this->grading()->encode($subject, 'final', 5.00);

        $subject->refresh();
        $this->assertSame('5.00', $subject->final_grade);
        $this->assertSame(SubjectRemark::Failed, $subject->remark);
    }

    public function test_invalid_grades_are_rejected(): void
    {
        $basic = $this->basicEdSubject();
        $college = $this->collegeSubject();

        foreach ([[$basic, 'q1', 55], [$basic, 'q1', 101], [$basic, 'prelim', 90], [$college, 'prelim', 2.1], [$college, 'prelim', 101]] as [$subject, $period, $value]) {
            try {
                $this->grading()->encode($subject, $period, $value);
                $this->fail("Grade {$value} for {$period} should have been rejected");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, Grade::query()->count());
    }

    public function test_changing_a_recorded_grade_needs_a_reason_and_is_audited(): void
    {
        $user = $this->userWithRole('teacher');
        $this->actingAs($user);
        $subject = $this->basicEdSubject();
        $this->grading()->encode($subject, 'q1', 80, $user);

        try {
            $this->grading()->encode($subject, 'q1', 85, $user);
            $this->fail('Change without reason should be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('change_reason', $e->errors());
        }

        $this->grading()->encode($subject, 'q1', 85, $user, 'Recomputed quiz scores');

        $grade = Grade::query()->sole();
        $audit = Audit::query()->where('auditable_type', Grade::class)->where('event', 'updated')->sole();
        $this->assertSame('85.00', $grade->grade);
        $this->assertEquals(80, $audit->old_values['grade']);
        $this->assertEquals(85, $audit->new_values['grade']);
        $this->assertSame('Recomputed quiz scores', $audit->new_values['change_reason']);
        $this->assertSame($user->id, (int) $audit->user_id);
    }

    public function test_dropped_and_incomplete_subjects(): void
    {
        $subject = $this->basicEdSubject();
        $this->grading()->markIncomplete($subject);
        $this->assertSame(SubjectRemark::Incomplete, $subject->fresh()->remark);

        app(EnrollmentService::class)->dropSubject($subject->enrollment, Subject::query()->where('code', 'MATH4')->first());
        $this->expectException(ValidationException::class);
        $this->grading()->encode($subject->fresh(), 'q1', 90);
    }

    public function test_teacher_encodes_a_whole_class_on_the_encode_page(): void
    {
        $teacher = $this->teacherWithPages('registrar.encode_grades');
        $this->actingAs($teacher);

        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, ['ENG7', 'MATH7']);
        $section = $this->section($g7, 'Rizal');
        $service = app(EnrollmentService::class);
        $a = $service->enroll(Student::factory()->create(['last_name' => 'Abad']), $this->fullYear, $g7, null, $section);
        $b = $service->enroll(Student::factory()->create(['last_name' => 'Bautista']), $this->fullYear, $g7, null, $section);
        $math = Subject::query()->where('code', 'MATH7')->firstOrFail();
        $aMath = $a->subjects()->where('subject_id', $math->id)->sole();
        $bMath = $b->subjects()->where('subject_id', $math->id)->sole();
        $this->assignInstructor($teacher, $section, $math, $this->fullYear); // only the class's instructor encodes

        $page = Livewire::test(EncodeGrades::class)
            ->fillForm(['level' => 'basic', 'term_id' => $this->fullYear->id, 'section_id' => $section->id, 'subject_id' => $math->id])
            ->assertSet('data.period', 'q1') // the first grading period opens, as on the faculty portal
            ->assertCanSeeTableRecords([$aMath, $bMath])
            ->assertSee($a->student->student_no)
            ->assertSee($b->student->student_no)
            ->set("grades.{$aMath->id}", '88')->set("grades.{$bMath->id}", '92')
            ->callAction($save = TestAction::make('saveGrades')->table()) // typed in the roster, saved together
            ->assertNotified('Grades saved');

        $this->assertSame('88.00', $aMath->fresh('grades')->gradeFor('q1')->grade);
        $this->assertSame('92.00', $bMath->fresh('grades')->gradeFor('q1')->grade);
        $this->assertSame($teacher->id, $bMath->fresh('grades')->gradeFor('q1')->encoded_by);

        // Changing a recorded grade asks for the reason; with it, it saves.
        $page->set("grades.{$aMath->id}", '90')
            ->mountAction($save)->callMountedAction()->assertHasFormErrors(['change_reason' => 'required']);
        $this->assertSame('88.00', $aMath->fresh('grades')->gradeFor('q1')->grade);
        $page->fillForm(['change_reason' => 'Encoding error'])->callMountedAction()->assertNotified('Grades saved');
        $this->assertSame('90.00', $aMath->fresh('grades')->gradeFor('q1')->grade);

        // An out-of-range grade is refused on its row, and nothing of that save is kept.
        $page->set("grades.{$aMath->id}", '91')->set("grades.{$bMath->id}", '150')
            ->mountAction($save)->fillForm(['change_reason' => 'typo'])->callMountedAction()
            ->assertNotified('Grades not saved')
            ->assertHasErrors(["grades.{$bMath->id}"]);
        $this->assertSame(['90.00', '92.00'], [$aMath->fresh('grades')->gradeFor('q1')->grade, $bMath->fresh('grades')->gradeFor('q1')->grade]);
    }

    public function test_encode_page_is_limited_to_users_with_grade_permission(): void
    {
        $this->actingAs($this->userWithRole('cashier'));
        $this->get(EncodeGrades::getUrl())->assertForbidden();

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(EncodeGrades::getUrl())->assertForbidden(); // faculty encode in the Faculty Portal

        $this->actingAs($this->teacherWithPages('registrar.encode_grades'));
        $this->get(EncodeGrades::getUrl())->assertOk();
    }
}
