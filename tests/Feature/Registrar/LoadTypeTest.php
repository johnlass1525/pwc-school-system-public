<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class LoadTypeTest extends RegistrarTestCase
{
    /**
     * BSIT: 1st Year 1st Sem = PROG1, GE1, NSTP1; 2nd Year 1st Sem = PROG3 (needs PROG2), DB1.
     * 1st Year 2nd Sem = PROG2 (needs PROG1).
     */
    private function bsitCurriculum(): array
    {
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['PROG1', 'GE1', 'NSTP1'], $bsit);
        $this->curriculum($this->level('COL1'), TermType::SecondSemester, ['PROG2'], $bsit, $curriculum);
        $this->curriculum($this->level('COL2'), TermType::FirstSemester, ['PROG3', 'DB1'], $bsit, $curriculum);
        $line = fn ($code) => $curriculum->subjects()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
        $line('PROG2')->prerequisites()->attach(Subject::query()->where('code', 'PROG1')->value('id'));
        $line('PROG3')->prerequisites()->attach(Subject::query()->where('code', 'PROG2')->value('id'));

        return [$bsit, $curriculum];
    }

    private function codes(Enrollment $e): array
    {
        return $e->subjects()->with('subject')->get()->pluck('subject.code')->sort()->values()->all();
    }

    private function id(string $code): int
    {
        return Subject::query()->where('code', $code)->value('id');
    }

    public function test_block_section_enrolls_the_whole_year_level_and_semester(): void
    {
        [$bsit, $curriculum] = $this->bsitCurriculum();
        $e = app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $curriculum->id]), $this->firstSem, $this->level('COL1'), $bsit);

        $this->assertSame(LoadType::Block, $e->load_type);
        $this->assertSame(['GE1', 'NSTP1', 'PROG1'], $this->codes($e));
    }

    public function test_irregular_student_takes_only_chosen_subjects_including_back_subjects(): void
    {
        [$bsit, $curriculum] = $this->bsitCurriculum();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);

        // 2nd year irregular: DB1 (own level) plus back subject GE1 from 1st year.
        $e = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL2'), $bsit, null, null, [$this->id('DB1'), $this->id('GE1')]);

        $this->assertSame(LoadType::Irregular, $e->load_type);
        $this->assertSame(['DB1', 'GE1'], $this->codes($e));
    }

    public function test_offer_lists_this_semester_across_years_minus_passed_and_flags_prerequisites(): void
    {
        [$bsit, $curriculum] = $this->bsitCurriculum();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $first = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit, null, null, [$this->id('GE1')]);
        foreach (['prelim', 'midterm', 'final'] as $p) {
            app(GradingService::class)->encode($first->subjects()->sole()->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $p, $this->collegePercent(2.00));
        }

        $offer = app(EnrollmentService::class)->offerableSubjects($student->fresh(), $curriculum, $this->firstSem, $this->level('COL2'))
            ->mapWithKeys(fn ($o) => [$o['line']->subject->code => [$o['unmet'], $o['own_level']]])->all();

        $this->assertSame([
            'PROG1' => ['', false],
            'NSTP1' => ['', false],
            'PROG3' => ['PROG2', true],
            'DB1' => ['', true],
        ], $offer, 'GE1 passed → not offered; PROG2 is a 2nd-sem subject → not offered; PROG3 flagged');
    }

    public function test_irregular_choices_are_validated(): void
    {
        [$bsit, $curriculum] = $this->bsitCurriculum();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $service = app(EnrollmentService::class);

        foreach ([
            [[$this->id('PROG3')], 'needs PROG2'],               // prerequisite not passed
            [[$this->id('PROG2')], 'not offered this semester'], // 2nd semester subject
            [[], 'at least one'],
        ] as [$ids, $message]) {
            try {
                $service->enroll($student, $this->firstSem, $this->level('COL2'), $bsit, null, null, $ids);
                $this->fail("Should reject: {$message}");
            } catch (ValidationException $e) {
                $this->assertStringContainsString($message, collect($e->errors())->flatten()->implode(' '));
            }
        }

        $this->assertSame(0, Enrollment::query()->count());
    }

    public function test_enroll_form_irregular_with_ticked_subjects(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        [$bsit, $curriculum] = $this->bsitCurriculum();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);

        $form = Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->firstSem->id, 'grade_level_id' => $this->level('COL2')->id])
            ->assertSchemaStateSet(['program_id' => $bsit->id, 'curriculum_id' => $curriculum->id, 'load_type' => LoadType::Block])
            ->fillForm(['load_type' => 'irregular'])
            // Own year level subjects that can be taken are pre-ticked (DB1; PROG3 needs PROG2).
            ->assertSchemaStateSet(['subject_ids' => [(string) $this->id('DB1')]])
            ->fillForm(['subject_ids' => [(string) $this->id('DB1'), (string) $this->id('NSTP1')]])
            ->call('create')
            ->assertHasNoFormErrors();

        $e = Enrollment::query()->sole();
        $this->assertSame(LoadType::Irregular, $e->load_type);
        $this->assertSame(['DB1', 'NSTP1'], $this->codes($e));

        // A ticked subject with unmet prerequisites is refused on the field.
        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => Student::factory()->create(['curriculum_id' => $curriculum->id])->id, 'term_id' => $this->firstSem->id, 'grade_level_id' => $this->level('COL2')->id, 'load_type' => 'irregular'])
            ->fillForm(['subject_ids' => [(string) $this->id('PROG3')]])
            ->call('create')
            ->assertHasFormErrors(['subject_ids.0']); // disabled (prerequisite not passed) can't be submitted
        $this->assertSame(1, Enrollment::query()->count());
        $this->assertNotNull(Curriculum::query()->first());
    }
}
