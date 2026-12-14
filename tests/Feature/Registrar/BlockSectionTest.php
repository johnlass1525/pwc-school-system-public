<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Block and non-block sections: block-load students enroll in block sections (the full curriculum load), irregular
 * students in non-block sections and take subjects that non-block sections offer. Class programs shows the coverage.
 */
class BlockSectionTest extends RegistrarTestCase
{
    private Curriculum $curriculum;

    private Section $block;

    private Section $open;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001', 'NSTP 001'], $bsit);
        $this->block = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $this->open = Section::query()->create(['school_year_id' => $this->year->id, 'grade_level_id' => $this->level('COL1')->id, 'program_id' => $bsit->id, 'name' => 'BSIT IRREG', 'is_block' => false, 'capacity' => 40]);
    }

    private function schedule(Section $section, string $code, string $from): ClassSchedule
    {
        return app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $this->curriculum->id, 'days' => ['M', 'W'], 'time_from' => $from, 'time_to' => date('H:i', strtotime($from) + 3600), 'offering_type' => 'regular',
        ]);
    }

    private function subjectId(string $code): int
    {
        return Subject::query()->where('code', $code)->value('id');
    }

    public function test_block_load_needs_a_block_section_and_irregular_a_non_block_one(): void
    {
        $service = app(EnrollmentService::class);
        $program = $this->curriculum->program;

        try {
            $service->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $program, $this->open);
            $this->fail('Block load in a non-block section');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('BSIT IRREG is a non-block section', $e->errors()['section_id'][0]);
        }

        try {
            $service->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $program, $this->block, null, [$this->subjectId('ITCC 001')]);
            $this->fail('Irregular load in a block section');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('BSIT 1-A is a block section', $e->errors()['section_id'][0]);
        }

        $this->assertSame(3, $service->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $program, $this->block)->subjects()->count());
        $this->assertSame(1, $service->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $program, $this->open, null, [$this->subjectId('ITCC 001')])->subjects()->count());
    }

    public function test_irregular_students_take_subjects_any_section_schedules(): void
    {
        config(['curriculum.subjects_require_schedule' => true]);
        $this->schedule($this->block, 'ITCC 001', '08:00');
        $this->schedule($this->block, 'GECC 001', '09:00');
        $this->schedule($this->block, 'NSTP 001', '10:00');
        $this->schedule($this->open, 'GECC 001', '13:00');
        $this->schedule($this->open, 'NSTP 001', '14:00');
        $service = app(EnrollmentService::class);
        $student = Student::factory()->create();

        // What any section offers, block or non-block (advising picks the section per subject, user request 2026-12-11).
        $offer = $service->offerableSubjects($student, $this->curriculum, $this->firstSem, $this->level('COL1'));
        $this->assertSame(['GECC 001', 'ITCC 001', 'NSTP 001'], $offer->map(fn ($o) => $o['line']->subject->code)->sort()->values()->all());

        $enrollment = $service->enroll($student, $this->firstSem, $this->level('COL1'), $this->curriculum->program, $this->open, null, [$this->subjectId('GECC 001')]);
        $changes = app(ChangeOfSubjectsService::class);
        $nstp = Subject::query()->where('code', 'NSTP 001')->firstOrFail();

        // Add subjects (user decision 2026-12-03): any section, block or non-block, for irregular students too.
        $this->assertEqualsCanonicalizing([$this->block->id, $this->open->id], array_keys($changes->sectionOptions($enrollment, $nstp)));
        $this->assertSame('BSIT 1-A (Block) · M-W 10:00 AM - 11:00 AM', $changes->sectionOptions($enrollment, $nstp)[$this->block->id]);
        $this->assertSame(['ITCC 001', 'NSTP 001'], Subject::query()->whereIn('id', array_keys($changes->subjectOptions($enrollment, $this->curriculum, false)))->orderBy('code')->pluck('code')->all());
        $this->assertSame($this->block->id, $changes->add($enrollment, $nstp, $this->block, 'Back subject')->effectiveSectionId());

        // "Show all subjects" lists other courses' subjects scheduled in any section.
        $bsed = $this->program('BSEd', Department::College);
        $bsedCurriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['GE1'], $bsed);
        $bsedBlock = $this->section($this->level('COL1'), 'BSEd 1-A', $bsed);
        app(ClassScheduleService::class)->save(['term_id' => $this->firstSem->id, 'section_id' => $bsedBlock->id, 'subject_id' => $this->subjectId('GE1'),
            'curriculum_id' => $bsedCurriculum->id, 'days' => ['F'], 'time_from' => '08:00', 'time_to' => '09:00', 'offering_type' => 'regular']);
        $all = Subject::query()->whereIn('id', array_keys($changes->subjectOptions($enrollment, null, true)))->orderBy('code')->pluck('code')->all();
        $this->assertSame(['GE1', 'ITCC 001'], $all);
    }

    public function test_class_programs_marks_new_sections_and_shows_coverage(): void
    {
        $this->schedule($this->block, 'ITCC 001', '08:00');
        $form = [
            'level' => 'college', 'program_id' => $this->curriculum->program_id, 'curriculum_id' => $this->curriculum->id, 'grade_level_id' => $this->level('COL1')->id,
            'term_id' => $this->firstSem->id,
        ];

        $page = Livewire::test(ClassPrograms::class)
            ->fillForm([...$form, 'section_id' => $this->block->id])
            ->assertSee('BSIT 1-A (Block)')
            ->assertSee('BSIT IRREG (Non-block)')
            ->assertSee('Block section: 1 of 3 curriculum subjects scheduled. Missing: GECC 001, NSTP 001.');

        $page->fillForm([...$form, 'section_id' => null, 'new_section' => 'BSIT 1-B', 'new_section_is_block' => false,
            'subject_id' => $this->subjectId('GECC 001'), 'offering_type' => 'regular', 'days' => ['T'], 'time_from' => '08:00', 'time_to' => '09:00'])
            ->call('add')
            ->assertHasNoFormErrors();

        $this->assertFalse(Section::query()->where('name', 'BSIT 1-B')->sole()->is_block);
        $page->assertSee('Non-block section: 1 of 3 curriculum subjects scheduled.');
    }
}
