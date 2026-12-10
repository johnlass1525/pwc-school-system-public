<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Admission\AdmissionRequirements;
use App\Modules\Registrar\Filament\Pages\EntranceDataPage;
use App\Modules\Registrar\Models\AdmissionRequirement;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Registrar > Admission Requirements: documents presented on admission, per department, course and school year. */
class AdmissionRequirementsTest extends RegistrarTestCase
{
    public function test_registrar_sets_requirements_that_entrance_data_lists(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $program = $this->program('BSIT', Department::College);

        Livewire::test(AdmissionRequirements::class)
            ->assertSee('No admission requirements yet')
            ->callAction(TestAction::make('create')->table(), ['name' => 'Form 138 (Report Card)', 'sort' => 1, 'is_active' => true])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('create')->table(), ['name' => 'Honorable Dismissal', 'department' => Department::College->value,
                'program_id' => $program->id, 'school_year_id' => $this->year->id, 'sort' => 2, 'is_active' => true])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('create')->table(), ['name' => 'Kinder Certificate', 'department' => Department::Elementary->value, 'is_active' => true])
            ->assertHasNoActionErrors()
            ->assertSee(['Form 138 (Report Card)', 'All departments', 'All courses', 'All school years', 'Honorable Dismissal', 'BSIT', '2026-2027']);

        $honorable = AdmissionRequirement::query()->where('name', 'Honorable Dismissal')->sole();
        $this->assertSame(Department::College, $honorable->department);

        Livewire::test(AdmissionRequirements::class)
            ->callAction(TestAction::make('edit')->table($honorable), ['name' => 'Honorable Dismissal / Transfer Credentials'])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('delete')->table(AdmissionRequirement::query()->where('name', 'Kinder Certificate')->sole()));
        $this->assertSoftDeleted('admission_requirements', ['name' => 'Kinder Certificate']);

        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101'], $program);
        $student = Student::factory()->create(['program_id' => $program->id, 'curriculum_id' => $curriculum->id, 'entry_term_id' => $this->firstSem->id]);
        Livewire::withQueryParams(['student' => $student->id])->test(EntranceDataPage::class)
            ->assertSeeInOrder(['Form 138 (Report Card)', 'Honorable Dismissal / Transfer Credentials'])
            ->assertDontSee(['Kinder Certificate', 'Please set the requirements']);
    }

    public function test_viewers_without_registrar_setup_cannot_change_requirements(): void
    {
        AdmissionRequirement::create(['name' => 'Form 138 (Report Card)']);
        $this->actingAs($this->userWithRole('school_head'));

        Livewire::test(AdmissionRequirements::class)
            ->assertOk()
            ->assertSee('Form 138 (Report Card)')
            ->assertActionHidden(TestAction::make('create')->table())
            ->assertActionHidden(TestAction::make('edit')->table(AdmissionRequirement::query()->sole()));
    }
}
