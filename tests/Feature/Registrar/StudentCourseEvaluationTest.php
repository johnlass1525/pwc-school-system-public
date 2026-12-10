<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\StudentCourseEvaluation;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/** Registrar > Student Course Evaluation (student residency evaluation). */
class StudentCourseEvaluationTest extends RegistrarTestCase
{
    public function test_shows_the_students_curriculum_residency_evaluation(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $program = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101', 'IT102'], $program);
        $this->curriculum($this->level('COL1'), TermType::SecondSemester, ['IT103'], $program, $curriculum);
        $student = Student::factory()->create(['first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Cruz', 'suffix' => null,
            'curriculum_id' => $curriculum->id, 'program_id' => $program->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $program);
        foreach ($enrollment->subjects()->with('subject')->get() as $line) {
            foreach (['prelim', 'midterm', 'final'] as $period) {
                app(GradingService::class)->encode($line->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $period,
                    $this->collegePercent($line->subject->code === 'IT101' ? 1.50 : 5.00));
            }
        }

        Livewire::test(StudentCourseEvaluation::class)
            ->assertDontSee('CURRICULUM RESIDENCY EVALUATION')
            ->fillForm(['student_id' => $student->id], 'form')
            ->assertSet('studentId', $student->id)
            ->assertSee(['JUAN CRUZ', 'CURRICULUM RESIDENCY EVALUATION']);

        // Linkable: ?student= opens it (asserted on the first render: updates escape "/"); Print gives the checklist PDF.
        Livewire::withQueryParams(['student' => $student->id])->test(StudentCourseEvaluation::class)
            ->assertSeeInOrder(['Student name', 'JUAN CRUZ', 'Course/Major', 'BSIT', '(2018-2019)', 'Total units required for this course', '9.0',
                'Year', '1st Year College', 'Total units taken', '6.0', 'GWA', '3.25'])
            ->assertSeeInOrder(['CURRICULUM RESIDENCY EVALUATION', 'Sub Code', 'Sub Desc', 'Total Unit', 'Credit Earned', 'Remark',
                '1st Year College, 1st Semester', 'IT101', '3.0(Unit)', 'Passed', '1.50', 'IT102', 'Failed', '5.00',
                'Total required units : 6.0', 'Total units credited : 3.0',
                '1st Year College, 2nd Semester', 'IT103', 'Total required units : 3.0', 'Total units credited : 0.0'])
            ->assertSeeHtml('re-pass')->assertSeeHtml('re-fail')
            ->assertActionHasUrl('print', route('documents.checklist', $student->id));
    }
}
