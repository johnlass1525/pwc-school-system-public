<?php

namespace Tests\Feature\Registrar;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\CopyClassPrograms;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ClassProgramCopyService;
use App\Modules\Registrar\Services\ClassScheduleService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Copy a school year and semester's sections and class schedules into another school year. */
class CopyClassProgramsTest extends RegistrarTestCase
{
    private Term $nextFirst;

    private Section $bsitA;

    private Section $bsedA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));

        $bsit = $this->program('BSIT', Department::College);
        $bsed = $this->program('BSEd', Department::College);
        $bsitCurriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $bsedCurriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['GE1'], $bsed);
        $this->bsitA = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $this->bsitA->update(['adviser_name' => 'Ms. Cruz', 'capacity' => 35]);
        $this->bsedA = Section::query()->create(['school_year_id' => $this->year->id, 'grade_level_id' => $this->level('COL1')->id, 'program_id' => $bsed->id, 'name' => 'BSEd IRREG', 'is_block' => false, 'capacity' => 40]);
        $room = Room::query()->create(['building' => 'Main', 'code' => '101', 'type' => 'classroom']);
        $teacher = Employee::factory()->create(['employment_status' => EmploymentStatus::Regular]);

        $save = fn (Section $s, string $code, string $from, $curriculum, array $extra = []) => app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $s->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $curriculum->id, 'days' => ['M', 'W'], 'time_from' => $from, 'time_to' => date('H:i', strtotime($from) + 3600),
            'offering_type' => 'regular', ...$extra,
        ]);
        $save($this->bsitA, 'ITCC 001', '08:00', $bsitCurriculum, ['room_id' => $room->id, 'instructor_id' => $teacher->id]);
        $save($this->bsitA, 'GECC 001', '09:00', $bsitCurriculum);
        $save($this->bsedA, 'GE1', '08:00', $bsedCurriculum);

        $next = SchoolYear::query()->create(['name' => '2027-2028', 'starts_on' => '2027-06-15', 'ends_on' => '2028-04-30']);
        $this->nextFirst = $next->terms()->create(['type' => TermType::FirstSemester]);
        $next->terms()->create(['type' => TermType::SecondSemester]);
    }

    public function test_copies_sections_and_schedules_into_the_next_school_year(): void
    {
        // BSIT 1-A already exists next year: it is reused; BSEd IRREG is created as a non-block section.
        $existing = Section::query()->create(['school_year_id' => $this->nextFirst->school_year_id, 'grade_level_id' => $this->level('COL1')->id, 'program_id' => $this->bsitA->program_id, 'name' => 'BSIT 1-A', 'capacity' => 40]);

        $report = app(ClassProgramCopyService::class)->copy($this->firstSem, $this->nextFirst);
        $this->assertSame(['sections_created' => 1, 'sections_reused' => 1, 'copied' => 3, 'skipped' => []], $report);

        $copied = ClassSchedule::query()->with(['section', 'subject'])->where('term_id', $this->nextFirst->id)->get();
        $this->assertSame(3, $copied->count());
        $itcc = $copied->firstWhere('subject.code', 'ITCC 001');
        $this->assertSame([$existing->id, 'M-W 8:00 AM - 9:00 AM'], [$itcc->section_id, $itcc->schedule_text]);
        $this->assertNotNull($itcc->room_id);
        $this->assertNotNull($itcc->instructor_id);
        $irreg = Section::query()->where('school_year_id', $this->nextFirst->school_year_id)->where('name', 'BSEd IRREG')->sole();
        $this->assertFalse($irreg->is_block);

        // Copying again skips what is already there (one schedule per subject and section).
        $again = app(ClassProgramCopyService::class)->copy($this->firstSem, $this->nextFirst);
        $this->assertSame([0, 2, 0, 3], [$again['sections_created'], $again['sections_reused'], $again['copied'], count($again['skipped'])]);
        $this->assertStringContainsString('already has a schedule', $again['skipped'][0]);
        $this->assertSame(3, ClassSchedule::query()->where('term_id', $this->nextFirst->id)->count());
    }

    public function test_one_course_without_instructors_and_only_into_the_same_kind_of_term(): void
    {
        $report = app(ClassProgramCopyService::class)->copy($this->firstSem, $this->nextFirst, $this->bsitA->program_id, false);
        $this->assertSame(2, $report['copied']);
        $this->assertSame(['BSIT 1-A'], Section::query()->where('school_year_id', $this->nextFirst->school_year_id)->pluck('name')->all());
        $this->assertTrue(ClassSchedule::query()->where('term_id', $this->nextFirst->id)->get()->every(fn ($s) => $s->instructor_id === null));

        $second = Term::query()->where('school_year_id', $this->nextFirst->school_year_id)->where('type', TermType::SecondSemester)->sole();
        $this->expectException(ValidationException::class);
        app(ClassProgramCopyService::class)->copy($this->firstSem, $second);
    }

    public function test_class_programs_lists_sections_of_every_school_year_and_reuses_them(): void
    {
        $form = [
            'level' => 'college', 'program_id' => $this->bsitA->program_id, 'curriculum_id' => \App\Modules\Registrar\Models\Curriculum::query()->where('program_id', $this->bsitA->program_id)->value('id'),
            'grade_level_id' => $this->level('COL1')->id, 'term_id_year' => '2027-2028', 'term_id' => $this->nextFirst->id,
        ];

        // 2027-2028 has no sections yet: last year's BSIT 1-A is offered.
        $page = Livewire::test(\App\Modules\Registrar\Filament\Pages\ClassPrograms::class)
            ->fillForm($form)
            ->assertFormFieldExists('section_id', fn ($field) => $field->getOptions() === [$this->bsitA->id => 'BSIT 1-A (Block) · from 2026-2027']);

        $page->fillForm([...$form, 'section_id' => $this->bsitA->id, 'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id'),
            'offering_type' => 'regular', 'days' => ['T'], 'time_from' => '13:00', 'time_to' => '14:00'])
            ->call('add')
            ->assertHasNoFormErrors();

        // The same section now exists in 2027-2028 (type, adviser and capacity kept) and holds the schedule.
        $reused = Section::query()->where('school_year_id', $this->nextFirst->school_year_id)->where('name', 'BSIT 1-A')->sole();
        $this->assertSame([true, 'Ms. Cruz', 35], [$reused->is_block, $reused->adviser_name, $reused->capacity]);
        $this->assertSame($reused->id, ClassSchedule::query()->where('term_id', $this->nextFirst->id)->sole()->section_id);
        $page->assertSet('data.section_id', $reused->id);

        // Now listed as this school year's own (no "from"), once.
        $page->fillForm($form)
            ->assertFormFieldExists('section_id', fn ($field) => $field->getOptions() === [$reused->id => 'BSIT 1-A (Block)']);
    }

    public function test_page_suggests_the_next_school_year_and_copies(): void
    {
        Livewire::test(CopyClassPrograms::class)
            ->assertSet('data.from_term_id', $this->firstSem->id)
            ->assertSet('data.to_term_id', $this->nextFirst->id)
            ->assertSee('3 class schedule(s) in 2 section(s) of 2026-2027 1st Semester will be copied to 2027-2028 1st Semester.')
            ->call('copy')
            ->assertHasNoErrors()
            ->assertSee('Copied 3 schedule(s). Sections: 2 created, 0 reused.');

        $this->assertSame(3, ClassSchedule::query()->where('term_id', $this->nextFirst->id)->count());

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(CopyClassPrograms::getUrl())->assertForbidden();
    }
}
