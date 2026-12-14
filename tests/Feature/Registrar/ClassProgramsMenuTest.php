<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\ClassesWithoutRoom;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\ClassProgramPerSubject;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\PrintClassProgram;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\SubjectOfferingPerDepartment;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ClassScheduleService;
use DOMDocument;
use DOMXPath;
use Livewire\Livewire;

/**
 * Enrollment > Class Programs: New Class Program/Sections, Use Previous Class Program, Print Class Program,
 * Class Program Per Subject, Subject Offering Per College/Dept, Class Program without Room Assignment.
 */
class ClassProgramsMenuTest extends RegistrarTestCase
{
    private ClassSchedule $withRoom;

    private ClassSchedule $noRoom;

    private ClassSchedule $grade7;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $this->curriculum($this->level('G7'), TermType::FullYear, ['MATH7']);
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $rizal = $this->section($this->level('G7'), 'Rizal');
        $room = Room::query()->create(['building' => 'Main', 'code' => '201', 'type' => 'classroom']);
        $save = fn ($section, $term, $code, $days, $from, $roomId = null, $curriculumId = null) => app(ClassScheduleService::class)->save([
            'term_id' => $term->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $curriculumId, 'days' => $days, 'time_from' => $from, 'time_to' => date('H:i', strtotime($from) + 3600),
            'room_id' => $roomId, 'offering_type' => 'regular',
        ]);
        $this->noRoom = $save($section, $this->firstSem, 'GECC 001', ['T', 'TH'], '08:00', null, $curriculum->id);
        $this->withRoom = $save($section, $this->firstSem, 'ITCC 001', ['M', 'W'], '08:00', $room->id, $curriculum->id);
        $this->grade7 = $save($rizal, $this->fullYear, 'MATH7', ['M', 'T', 'W', 'TH', 'F'], '07:30');
    }

    public function test_class_programs_dropdown_comes_after_rooms_monitoring_with_its_pages(): void
    {
        $html = $this->get(ClassPrograms::getUrl())->assertOk()->assertSee('New class program / sections')->getContent();
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $menu = $xpath->query('//li[@data-sidebar-section="class-programs"]/details')->item(0);
        $this->assertTrue($menu->hasAttribute('open'));
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();
        $this->assertSame(['New Class Program/Sections', 'Use Previous Class Program', 'Print Class Program', 'Class Program Per Subject',
            'Subject Offering Per College/Dept', 'Class Program without Room Assignment'], $labels);

        $sections = collect(iterator_to_array($xpath->query('//li[@data-group-label="Enrollment"]//li[@data-sidebar-section]')))->map->getAttribute('data-sidebar-section')->all();
        $this->assertSame(['rooms-monitoring', 'class-programs', 'faculty', 'advising-scheduling', 'change-of-subjects', 'statistics', 'reports'], $sections);
    }

    public function test_new_class_program_asks_college_or_basic_education_first(): void
    {
        $page = Livewire::test(ClassPrograms::class)
            ->assertFormFieldIsHidden('program_id')
            ->assertFormFieldIsHidden('bed_grade_level_id');

        // College: the course form as before.
        $page->fillForm(['level' => 'college'])
            ->assertFormFieldIsVisible('program_id')
            ->assertFormFieldIsHidden('bed_grade_level_id');

        // Basic Education, Grade 7: grade level only (no strand), Full year, the grade level's own subjects.
        $page->fillForm(['level' => 'bed', 'bed_grade_level_id' => $this->level('G7')->id])
            ->assertFormFieldIsHidden('program_id')
            ->assertFormFieldIsHidden('bed_program_id')
            ->assertSet('data.term_id', $this->fullYear->id)
            ->assertSee('MATH7 - MATH7')
            ->fillForm(['new_section' => 'Bonifacio', 'subject_id' => Subject::query()->where('code', 'MATH7')->value('id'),
                'offering_type' => 'regular', 'days' => ['M', 'W', 'F'], 'time_from' => '09:00', 'time_to' => '10:00'])
            ->call('add')
            ->assertHasNoFormErrors();

        $class = ClassSchedule::query()->whereHas('section', fn ($q) => $q->where('name', 'Bonifacio'))->sole();
        $this->assertSame([$this->fullYear->id, $this->level('G7')->id, null], [$class->term_id, $class->section->grade_level_id, $class->section->program_id]);
    }

    public function test_basic_education_senior_high_uses_the_strand_curriculum(): void
    {
        $academics = $this->program('ACADEMICS', Department::SeniorHigh);
        $curriculum = $this->curriculum($this->level('G11'), TermType::FirstSemester, ['ORALCOM'], $academics);
        $this->curriculum($this->level('G11'), TermType::SecondSemester, ['STATS'], $academics, $curriculum);

        Livewire::test(ClassPrograms::class)
            ->fillForm(['level' => 'bed', 'bed_grade_level_id' => $this->level('G11')->id])
            ->assertFormFieldIsVisible('bed_program_id')
            ->fillForm(['bed_program_id' => $academics->id])
            ->assertSet('data.bed_curriculum_id', $curriculum->id)
            ->assertSet('data.term_id', $this->fullYear->id)
            // Full year: both semesters' subjects of the strand.
            ->assertSeeInOrder(['ORALCOM - ORALCOM', 'STATS - STATS'])
            ->fillForm(['new_section' => 'G11 Academics B', 'subject_id' => Subject::query()->where('code', 'ORALCOM')->value('id'),
                'offering_type' => 'regular', 'days' => ['T', 'TH'], 'time_from' => '13:00', 'time_to' => '14:00'])
            ->call('add')
            ->assertHasNoFormErrors();

        $class = ClassSchedule::query()->whereHas('section', fn ($q) => $q->where('name', 'G11 Academics B'))->sole();
        $this->assertSame([$academics->id, $curriculum->id], [$class->section->program_id, $class->curriculum_id]);
    }

    public function test_print_class_program_shows_the_section_in_day_order(): void
    {
        Livewire::test(PrintClassProgram::class)
            ->fillForm(['term_id_year' => '2026-2027', 'term_id' => $this->firstSem->id, 'section_id' => $this->withRoom->section_id])
            ->assertSeeInOrder(['ITCC 001', 'GECC 001'])   // Monday before Tuesday
            ->assertSee('Total units (2 subjects)')
            ->callAction('print')
            ->assertNotified('Printout ready');
    }

    public function test_lists_per_subject_per_department_and_without_room(): void
    {
        Livewire::test(ClassProgramPerSubject::class)->assertCanSeeTableRecords([$this->withRoom, $this->noRoom]);

        Livewire::test(SubjectOfferingPerDepartment::class)
            ->assertCanSeeTableRecords([$this->withRoom, $this->noRoom])
            ->filterTable('department', Department::JuniorHigh->value)
            ->assertCanSeeTableRecords([$this->grade7])
            ->assertCanNotSeeTableRecords([$this->withRoom]);

        Livewire::test(ClassesWithoutRoom::class)
            ->assertCanSeeTableRecords([$this->noRoom])
            ->assertCanNotSeeTableRecords([$this->withRoom])
            ->callAction('print')
            ->assertNotified('Printout ready');
    }
}
