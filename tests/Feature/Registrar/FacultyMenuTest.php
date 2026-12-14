<?php

namespace Tests\Feature\Registrar;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Faculty\FacultyLoadSummary;
use App\Modules\Registrar\Filament\Pages\Faculty\FacultyReports;
use App\Modules\Registrar\Filament\Pages\Faculty\LoadingScheduling;
use App\Modules\Registrar\Filament\Pages\Faculty\PlottedLoad;
use App\Modules\Registrar\Filament\Pages\Faculty\Substitution;
use App\Modules\Registrar\Filament\Pages\Faculty\TeachingLoadAssignment;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\ClassSubstitution;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\FacultyLoadService;
use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Enrollment > Faculty: Subjects Faculty Can Teach, Loading/Scheduling, Substitution, View/Print Plotted Load,
 * Teaching Load Assignment, Summary of Faculty Load, Reports.
 */
class FacultyMenuTest extends RegistrarTestCase
{
    private Employee $cruz;

    private Employee $reyes;

    private ClassSchedule $itcc;

    private ClassSchedule $gecc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        Subject::query()->where('code', 'ITCC 001')->update(['lec_units' => 2, 'lab_units' => 1, 'units' => 3]);
        Subject::query()->where('code', 'GECC 001')->update(['lec_units' => 3, 'lab_units' => 0, 'units' => 3]);
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $this->cruz = Employee::factory()->create(['employment_status' => EmploymentStatus::Regular, 'last_name' => 'Cruz', 'max_load_units' => 3]);
        $this->reyes = Employee::factory()->create(['employment_status' => EmploymentStatus::Regular, 'last_name' => 'Reyes']);
        app(FacultyLoadService::class)->setSubjects($this->cruz, [Subject::query()->where('code', 'ITCC 001')->value('id')], 3);
        app(FacultyLoadService::class)->setSubjects($this->reyes, Subject::query()->whereIn('code', ['ITCC 001', 'GECC 001'])->pluck('id')->all(), null);

        $save = fn (string $code, array $days, string $from) => app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $curriculum->id, 'days' => $days, 'time_from' => $from, 'time_to' => date('H:i', strtotime($from) + 5400), 'offering_type' => 'regular',
        ]);
        $this->itcc = $save('ITCC 001', ['M', 'W'], '08:00');
        $this->gecc = $save('GECC 001', ['T', 'TH'], '08:00');
    }

    public function test_faculty_dropdown_comes_first_with_its_pages(): void
    {
        $html = $this->get(FacultySubjects::getUrl())->assertOk()->getContent();
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $menu = $xpath->query('//li[@data-sidebar-section="faculty"]/details')->item(0);
        $this->assertTrue($menu->hasAttribute('open'));
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();
        $this->assertSame(['Subjects Faculty Can Teach', 'Loading/Scheduling', 'Substitution', 'View/Print Plotted Load',
            'Teaching Load Assignment', 'Summary of Faculty Load', 'Reports'], $labels);

        $sections = collect(iterator_to_array($xpath->query('//li[@data-group-label="Enrollment"]//li[@data-sidebar-section]')))->map->getAttribute('data-sidebar-section')->all();
        $this->assertSame(['rooms-monitoring', 'class-programs', 'faculty', 'advising-scheduling', 'change-of-subjects', 'statistics', 'reports'], $sections);
    }

    public function test_loading_assigns_and_changes_instructors_with_the_load_rules(): void
    {
        $page = fn () => Livewire::test(LoadingScheduling::class);
        $page()->assertCanSeeTableRecords([$this->itcc, $this->gecc])
            ->callTableAction('assign', $this->itcc, ['employee_id' => $this->cruz->id]);
        $this->assertSame($this->cruz->id, $this->itcc->fresh()->instructor_id);

        // Cruz can't teach GECC 001: refused (the dialog stays open with the reason), nothing changes.
        $page()->callTableAction('assign', $this->gecc, ['employee_id' => $this->cruz->id])->assertNotified();
        $this->assertNull($this->gecc->fresh()->instructor_id);

        // Change ITCC 001 to Reyes.
        $page()->callTableAction('assign', $this->itcc->fresh(), ['employee_id' => $this->reyes->id]);
        $this->assertSame($this->reyes->id, $this->itcc->fresh()->instructor_id);

        $page()->filterTable('instructor', 'tba')->assertCanSeeTableRecords([$this->gecc])->assertCanNotSeeTableRecords([$this->itcc]);
    }

    public function test_substitution_checks_and_records_the_substitute(): void
    {
        $service = app(FacultyLoadService::class);
        $service->assign($this->reyes, $this->itcc);
        $service->assign($this->reyes, $this->gecc);

        // Reyes is the instructor; a substitute must be someone else.
        try {
            $service->substitute($this->itcc->fresh('subject'), $this->reyes, '2026-12-07', '2026-12-11', 'Sick leave');
            $this->fail('The instructor substituted for himself');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('substitute_id', $e->errors());
        }

        $sub = $service->substitute($this->itcc->fresh('subject'), $this->cruz, '2026-12-07', '2026-12-11', 'Sick leave');
        $this->assertSame([$this->cruz->id, 'Sick leave'], [$sub->substitute_id, $sub->reason]);

        // Cruz can't teach GECC 001.
        $this->expectException(ValidationException::class);
        $service->substitute($this->gecc->fresh('subject'), $this->cruz, '2026-12-07', '2026-12-11', 'Sick leave');
    }

    public function test_substitution_page_lists_and_creates(): void
    {
        app(FacultyLoadService::class)->assign($this->reyes, $this->itcc);

        Livewire::test(Substitution::class)
            ->callAction('substitute', ['class_schedule_id' => $this->itcc->id, 'substitute_id' => $this->cruz->id,
                'starts_on' => '2026-12-07', 'ends_on' => '2026-12-08', 'reason' => 'Seminar'])
            ->assertNotified();

        $sub = ClassSubstitution::query()->sole();
        Livewire::test(Substitution::class)->assertCanSeeTableRecords([$sub])->assertSee('Seminar');
    }

    public function test_plotted_load_assignment_summary_and_reports(): void
    {
        $service = app(FacultyLoadService::class);
        $service->assign($this->reyes, $this->itcc);
        $service->assign($this->reyes, $this->gecc);

        $plot = $service->plot($this->reyes, $this->firstSem);
        $this->assertSame(['ITCC 001'], collect($plot['M'])->map(fn ($c) => $c->subject->code)->all());
        $this->assertSame(['GECC 001'], collect($plot['TH'])->map(fn ($c) => $c->subject->code)->all());
        $this->assertSame([], $plot['F']);

        $form = ['term_id_year' => '2026-2027', 'term_id' => $this->firstSem->id, 'employee_id' => $this->reyes->id];
        Livewire::test(PlottedLoad::class)->fillForm($form)->assertSee('Mon')->assertSee('Thu')->assertDontSee('Fri')->assertSee('6.0 units')
            ->callAction('print')->assertNotified('Printout ready');
        Livewire::test(TeachingLoadAssignment::class)->fillForm($form)->assertSee('Total teaching load (2 classes)')->assertSee('Conforme');

        $summary = collect($service->summary($this->firstSem))->keyBy(fn ($r) => $r['employee']->last_name);
        $this->assertSame([2, 6.0, 'No maximum set'], [$summary['Reyes']['classes'], $summary['Reyes']['units'], $summary['Reyes']['status']]);
        $this->assertSame('No load', $summary['Cruz']['status']);
        Livewire::test(FacultyLoadSummary::class)->fillForm(['term_id_year' => '2026-2027', 'term_id' => $this->firstSem->id])->assertSee('No maximum set');

        Livewire::test(FacultyReports::class)->assertCanSeeTableRecords([$this->itcc, $this->gecc])
            ->callAction('print')->assertNotified('Printout ready');
    }
}
