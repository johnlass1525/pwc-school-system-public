<?php

namespace Tests\Feature\Registrar;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\FacultyLoadService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class FacultySubjectsTest extends RegistrarTestCase
{
    private Employee $teacher;

    /** @var array<string, int> */
    private array $subjects;

    private \App\Modules\Registrar\Models\Section $sectionA;

    private \App\Modules\Registrar\Models\Section $sectionB;

    protected function setUp(): void
    {
        parent::setUp();

        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001', 'ITEP 208'], $bsit);
        Subject::query()->where('code', 'ITCC 001')->update(['lec_units' => 2, 'lab_units' => 1, 'units' => 3]);
        Subject::query()->where('code', 'ITEP 208')->update(['lec_units' => 2, 'lab_units' => 1, 'units' => 3]);
        Subject::query()->where('code', 'GECC 001')->update(['lec_units' => 3, 'lab_units' => 0, 'units' => 3]);
        $this->subjects = Subject::query()->pluck('id', 'code')->all();
        $this->sectionA = $this->section($this->level('COL1'), 'EAC3A', $bsit);
        $this->sectionB = $this->section($this->level('COL1'), 'EIRREG', $bsit);
        $this->teacher = Employee::factory()->create(['employment_status' => EmploymentStatus::Regular, 'last_name' => 'Geverola', 'first_name' => 'Grecelda']);
    }

    private function slot(string $code, array $o = []): array
    {
        return [
            'term_id' => $this->firstSem->id, 'section_id' => $this->sectionA->id, 'subject_id' => $this->subjects[$code],
            'component' => 'lec', 'days' => ['M', 'W', 'F'], 'time_from' => '17:05', 'time_to' => '19:05', 'offering_type' => 'regular', ...$o,
        ];
    }

    public function test_load_counts_each_subject_section_and_part_once(): void
    {
        $service = app(FacultyLoadService::class);
        $save = fn (array $d) => app(ClassScheduleService::class)->save($d);

        $save($this->slot('ITCC 001', ['instructor_id' => $this->teacher->id]));                                   // lec 2
        $save($this->slot('ITCC 001', ['instructor_id' => $this->teacher->id, 'days' => ['T'], 'time_from' => '07:30', 'time_to' => '09:00'])); // 2nd lec meeting: +0
        $save($this->slot('ITCC 001', ['instructor_id' => $this->teacher->id, 'component' => 'lab', 'days' => ['S'], 'time_from' => '08:00', 'time_to' => '11:00'])); // lab 1
        $save($this->slot('GECC 001', ['instructor_id' => $this->teacher->id, 'section_id' => $this->sectionB->id, 'days' => ['T', 'TH', 'SAT']])); // 3

        $this->assertSame(6.0, $service->load($this->teacher, $this->firstSem));
    }

    public function test_can_teach_list_and_maximum_load_are_enforced(): void
    {
        $service = app(FacultyLoadService::class);
        $service->setSubjects($this->teacher, [$this->subjects['ITCC 001'], $this->subjects['GECC 001']], 4);
        $this->teacher->refresh();

        // Not in the list.
        try {
            app(ClassScheduleService::class)->save($this->slot('ITEP 208', ['instructor_id' => $this->teacher->id]));
            $this->fail('ITEP 208 is not in the list');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('not set to teach ITEP 208', $e->errors()['instructor_id'][0]);
        }

        app(ClassScheduleService::class)->save($this->slot('ITCC 001', ['instructor_id' => $this->teacher->id])); // 2 units
        try {
            app(ClassScheduleService::class)->save($this->slot('GECC 001', ['instructor_id' => $this->teacher->id, 'days' => ['T']])); // +3 = 5 > 4
            $this->fail('Over the maximum load');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('over the maximum load of 4.0', $e->errors()['instructor_id'][0]);
        }
    }

    public function test_page_updates_the_list_assigns_and_removes_classes(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $open = app(ClassScheduleService::class)->save($this->slot('ITEP 208'));            // no instructor yet
        $other = app(ClassScheduleService::class)->save($this->slot('GECC 001', ['days' => ['T']]));

        $page = Livewire::test(FacultySubjects::class)
            ->fillForm(['employee_id' => $this->teacher->id, 'term_id' => $this->firstSem->id])
            ->assertSee('Geverola')
            ->callAction('updateSubjects', ['subject_ids' => [$this->subjects['ITEP 208']], 'max_load_units' => 12])
            ->assertNotified('List of subjects updated')
            ->assertSee('ITEP 208');

        $this->assertSame([$this->subjects['ITEP 208']], $this->teacher->teachableSubjects()->pluck('subjects.id')->all());
        $this->assertSame('12.0', $this->teacher->fresh()->max_load_units);

        // Only classes of subjects in the list are offered.
        $this->assertSame([$open->id], app(FacultyLoadService::class)->openClasses($this->teacher->fresh(), $this->firstSem)->pluck('id')->all());

        $page->callTableAction('assign', data: ['schedule_id' => $open->id])
            ->assertNotified('Class assigned')
            ->assertCanSeeTableRecords([$open->fresh()])
            ->assertCanNotSeeTableRecords([$other]);
        $this->assertSame($this->teacher->id, $open->fresh()->instructor_id);

        $page->callTableAction('remove', $open->fresh());
        $this->assertNull($open->fresh()->instructor_id);

        // Print
        $this->get(route('documents.faculty-load', ['employee' => $this->teacher->id, 'term' => $this->firstSem->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_access(): void
    {
        $this->actingAs($this->userWithRole('teacher'));
        $this->get(FacultySubjects::getUrl())->assertOk();          // view only
        $this->assertFalse(FacultySubjects::canEdit());

        $this->actingAs(\App\Models\User::factory()->create()->assignRole('hr_officer'));
        $this->get(FacultySubjects::getUrl())->assertForbidden();
        $this->get(route('documents.faculty-load', ['employee' => $this->teacher->id]))->assertForbidden();
    }
}
