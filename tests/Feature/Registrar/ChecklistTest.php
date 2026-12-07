<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;

class ChecklistTest extends RegistrarTestCase
{
    public function test_checklist_shows_status_per_curriculum_subject_and_totals(): void
    {
        $secondSem = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        $program = $this->program('BSEd', Department::College);
        $col1 = $this->level('COL1');
        $curriculum = $this->curriculum($col1, TermType::FirstSemester, ['GE1', 'PE1', 'EDUC101'], $program);
        $this->curriculum($col1, TermType::SecondSemester, ['GE2', 'EDUC102'], $program, $curriculum);
        $curriculum->subjects()->where('subject_id', Subject::query()->where('code', 'EDUC102')->value('id'))->first()
            ->prerequisites()->attach(Subject::query()->where('code', 'EDUC101')->value('id'));
        $elective = Subject::query()->create(['code' => 'ELEC1', 'name' => 'Elective', 'department' => Department::College, 'units' => 3]);

        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $first = app(EnrollmentService::class)->enroll($student, $this->firstSem, $col1, $program);
        app(EnrollmentService::class)->addSubject($first, $elective);
        $grades = ['GE1' => 1.75, 'PE1' => 2.00, 'EDUC101' => 5.00, 'ELEC1' => 1.50];
        foreach ($first->subjects()->with('subject')->get() as $es) {
            foreach (['prelim', 'midterm', 'final'] as $p) {
                app(GradingService::class)->encode($es->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $p, $this->collegePercent($grades[$es->subject->code]));
            }
        }
        app(EnrollmentService::class)->enroll($student, $secondSem, $col1, $program); // GE2 in progress; EDUC102 left out

        $c = app(ChecklistService::class)->build($student->fresh());

        $rows = collect($c['terms'])->flatMap(fn ($t) => $t['rows'])->keyBy('code');
        $this->assertSame('Passed', $rows['GE1']['status']);
        $this->assertSame('1.75', $rows['GE1']['grade']);
        $this->assertSame('2026-2027 1st Semester', $rows['GE1']['term']);
        $this->assertSame('Failed', $rows['EDUC101']['status']);
        $this->assertSame('Enrolled', $rows['GE2']['status']);
        $this->assertSame('Not taken', $rows['EDUC102']['status']);
        $this->assertSame('EDUC101', $rows['EDUC102']['unmet']);
        $this->assertSame('EDUC101', $rows['EDUC102']['prerequisites']);

        $this->assertSame(['units_required' => 15.0, 'units_earned' => 6.0, 'units_in_progress' => 3.0, 'subjects' => 5, 'passed' => 2, 'remaining' => 3], $c['totals']);
        $this->assertSame(['ELEC1'], collect($c['others'])->pluck('code')->all());
    }

    public function test_retake_shows_best_result_and_attempt_count(): void
    {
        $program = $this->program('BSEd', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['GE1'], $program);
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $summer = $this->year->terms()->create(['type' => TermType::Summer]);

        foreach ([[$this->firstSem, 5.00], [$summer, 2.50]] as [$term, $grade]) {
            $e = app(EnrollmentService::class)->enroll($student, $term, $this->level('COL1'), $program);
            $es = $e->subjects()->first() ?? $e->subjects()->create(['subject_id' => Subject::query()->where('code', 'GE1')->value('id')]);
            foreach (['prelim', 'midterm', 'final'] as $p) {
                app(GradingService::class)->encode($es->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $p, $this->collegePercent($grade));
            }
        }

        $row = collect(app(ChecklistService::class)->build($student->fresh())['terms'][0]['rows'])->firstWhere('code', 'GE1');
        $this->assertSame(['Passed', '2.50', 2], [$row['status'], $row['grade'], $row['attempts']]);
    }

    public function test_checklist_page_and_pdf(): void
    {
        $program = $this->program('BSEd', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['GE1'], $program);
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $basic = Student::factory()->create();

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(StudentResource::getUrl('checklist', ['record' => $student]))->assertOk()->assertSee('GE1')->assertSee('Not taken');
        $this->get(StudentResource::getUrl('checklist', ['record' => $basic]))->assertOk()->assertSee('No curriculum assigned');

        $pdf = $this->get(route('documents.checklist', $student))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get(route('documents.checklist', $basic))->assertNotFound();

        $this->actingAs(\App\Models\User::factory()->create()->assignRole('hr_officer'));
        $this->get(route('documents.checklist', $student))->assertForbidden();
    }
}
