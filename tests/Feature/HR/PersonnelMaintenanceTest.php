<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Pages\Personnel;
use App\Modules\HR\Filament\Pages\PersonnelBatchPrint;
use App\Modules\HR\Filament\Pages\PersonnelMaintenance;
use App\Modules\HR\Filament\Resources\Employees\Pages\EditEmployee;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeePersonnelRecord;
use App\Modules\HR\Services\EmployeeService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class PersonnelMaintenanceTest extends HrTestCase
{
    public function test_personnel_permissions_apply_to_each_screen_independently(): void
    {
        $awards = PersonnelMaintenance::getUrl(['screen' => PersonnelScreen::Awards->value]);
        $offenses = PersonnelMaintenance::getUrl(['screen' => PersonnelScreen::Offenses->value]);
        $this->get($awards)->assertRedirect('/admin/login');

        $employee = $this->hire();
        $staff = User::factory()->create();
        $staff->givePermissionTo(['hr.view', 'hr.manage', PageAccess::permission(PersonnelScreen::Awards->permissionKey())]);
        $this->actingAs($staff)->get($awards)->assertOk()->assertSee('Awards / Citations / Recognitions');
        $this->get($offenses)->assertForbidden();
        $this->get(PersonnelBatchPrint::getUrl())->assertForbidden();

        $this->actingAs($this->userWithRole('hr_officer'));
        foreach (PersonnelScreen::cases() as $screen) {
            if ($screen !== PersonnelScreen::BatchPrint) {
                $this->get(PersonnelMaintenance::getUrl(['screen' => $screen->value, 'employee' => $employee->id]))
                    ->assertOk()->assertSee($screen->label())->assertSee($employee->full_name);
            }
        }
        $this->get(PersonnelBatchPrint::getUrl())->assertOk()->assertSee('Select employees');
    }

    public function test_personnel_records_are_scoped_private_and_restorable(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $other = $this->hire();
        $otherRecord = $other->personnelRecords()->create(['kind' => PersonnelScreen::Family, 'title' => 'Other family member']);
        $award = $employee->personnelRecords()->create(['kind' => PersonnelScreen::Awards, 'title' => 'Service award']);

        $page = Livewire::withQueryParams(['screen' => PersonnelScreen::Family->value, 'employee' => $employee->id])
            ->test(PersonnelMaintenance::class);
        $page->callTableAction('create', data: [
            'title' => 'Sample Family Member', 'recorded_on' => '2015-01-02',
            'details' => ['relationship' => 'Child', 'occupation_or_school' => 'Sample school', 'notes' => 'Private family notes'],
        ])->assertHasNoTableActionErrors();

        $record = $employee->personnelRecords()->where('kind', PersonnelScreen::Family)->sole();
        $this->assertSame('Child', $record->details['relationship']);
        $this->assertStringNotContainsString('Sample Family Member', $record->getRawOriginal('title'));
        $this->assertStringNotContainsString('Private family notes', $record->getRawOriginal('details'));
        $page->assertCanSeeTableRecords([$record])->assertCanNotSeeTableRecords([$otherRecord, $award]);

        $page->mountTableAction('view', $record)->assertTableActionDataSet(['details.notes' => 'Private family notes']);
        $page->unmountTableAction()->callTableAction('edit', $record, data: ['title' => 'Updated family member'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Updated family member', $record->fresh()->title);
        $this->assertDatabaseHas('audits', ['auditable_type' => EmployeePersonnelRecord::class, 'auditable_id' => $record->id, 'event' => 'updated']);

        $page->callTableAction('delete', $record)->assertHasNoTableActionErrors();
        $this->assertSoftDeleted($record);
        $page->filterTable('trashed', false)->callTableAction('restore', $record)->assertHasNoTableActionErrors();
        $this->assertNotSoftDeleted($record);
        $page->resetTableFilters()->set('employeeId', $other->id)->assertCanSeeTableRecords([$otherRecord]);
    }

    public function test_skills_and_languages_share_the_201_file_and_protect_a_newer_edit(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['personnel_details' => ['address' => ['city' => 'Example City']]]);
        $olderProfile = Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()]);
        $query = ['screen' => PersonnelScreen::Skills->value, 'employee' => $employee->id];
        $olderSkills = Livewire::withQueryParams($query)->test(PersonnelMaintenance::class);
        Livewire::withQueryParams($query)->test(PersonnelMaintenance::class)
            ->fillForm(['items' => [['name' => 'Archiving', 'years' => '4', 'level' => 'Advanced']]], 'competenciesForm')
            ->call('saveCompetencies')->assertHasNoFormErrors([], 'competenciesForm');
        $olderSkills->fillForm(['items' => [['name' => 'Different skill']]], 'competenciesForm')
            ->call('saveCompetencies')->assertHasErrors(['competencies.items']);
        $olderProfile->call('save')->assertHasFormErrors(['personnel_details.skills']);

        Livewire::withQueryParams(['screen' => PersonnelScreen::Languages->value, 'employee' => $employee->id])
            ->test(PersonnelMaintenance::class)
            ->fillForm(['items' => [['name' => 'Cebuano', 'fluency' => 'Fluent', 'speak' => true, 'read' => true, 'write' => false]]], 'competenciesForm')
            ->call('saveCompetencies')->assertHasNoFormErrors([], 'competenciesForm');

        $this->assertSame('Example City', $employee->fresh()->personnel_details['address']['city']);
        $this->get(Personnel::getUrl(['employee' => $employee->id]))->assertOk()->assertSee(['Archiving', 'Cebuano']);
    }

    public function test_rehire_uses_the_same_profile_and_keeps_the_previous_contract_and_break(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $oldContract = $employee->currentContract;
        app(EmployeeService::class)->separate($employee, EmploymentStatus::Resigned, '2025-12-31');

        Livewire::withQueryParams(['screen' => PersonnelScreen::Rehire->value, 'employee' => $employee->id])
            ->test(PersonnelMaintenance::class)->callAction('rehire', data: [
                'position_id' => $oldContract->position_id, 'employment_status' => EmploymentStatus::Regular->value,
                'starts_on' => '2026-12-07', 'pay_basis' => 'monthly', 'rate' => 26000,
            ])->assertHasNoActionErrors()->assertNotified('Employee rehired');

        $employee->refresh();
        $this->assertNull($employee->date_separated);
        $this->assertSame('2024-06-03', $employee->date_hired->toDateString());
        $this->assertSame(EmploymentStatus::Regular, $employee->employment_status);
        $this->assertSame('2025-12-31', $oldContract->fresh()->ends_on->toDateString());
        $this->assertSame(2, $employee->contracts()->count());
        $this->assertSame($employee->currentContract->id, $employee->rehires()->sole()->employment_contract_id);
        $this->assertTrue($employee->employedOn(Carbon::parse('2025-12-31 15:00:00')));
        $this->assertFalse($employee->employedOn(Carbon::parse('2026-12-06')));
        $this->assertTrue($employee->employedOn(Carbon::parse('2026-12-07')));
    }

    public function test_batch_pdf_contains_each_selected_employee_and_audits_access(): void
    {
        $officer = $this->userWithRole('hr_officer');
        $employee = $this->hire();
        $archived = $this->hire(['last_name' => 'Rivera']);
        $archived->delete();
        $other = $this->hire();
        $url = route('documents.employee-201-batch', ['employees' => [$employee->id, $archived->id]]);

        $this->actingAs($this->userWithRole('school_head'))->get($url)->assertForbidden();
        $response = $this->actingAs($officer)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertGreaterThanOrEqual(2, preg_match_all('~/Type\s*/Page\b~', $response->getContent()));
        $this->assertEqualsCanonicalizing([$employee->id, $archived->id], Audit::query()->where('event', 'opened_201_file')
            ->where('auditable_type', Employee::class)->where('user_id', $officer->id)->pluck('auditable_id')->all());
        $this->assertDatabaseMissing('audits', ['event' => 'opened_201_file', 'auditable_id' => $other->id]);
    }
}
