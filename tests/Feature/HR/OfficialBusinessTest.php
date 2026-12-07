<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Filament\Pages\OfficialBusiness;
use App\Modules\HR\Models\EmployeeOfficialBusiness;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

class OfficialBusinessTest extends HrTestCase
{
    public function test_hr_can_save_day_ranges_and_partial_days_for_the_selected_employee(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $other = $this->hire(['last_name' => 'Rivera']);

        $this->get(OfficialBusiness::getUrl(['employee' => $employee->id]))->assertOk()
            ->assertSee($employee->full_name)->assertSee('New official business entry');

        $page = Livewire::withQueryParams(['employee' => $employee->id])->test(OfficialBusiness::class);
        $page->fillForm([
            'purpose' => 'Academic planning workshop',
            'destination' => 'Training Center',
            'starts_on' => '2026-11-28',
            'ends_on' => '2026-11-30',
            'comments' => 'Requested by the academic office.',
            'logout_verified' => true,
        ], 'entryForm')->call('saveEntry')->assertHasNoErrors()
            ->assertNotified('Official business entry saved')
            ->assertSee('Academic planning workshop')->assertSee('3 days')
            ->assertSet('data.purpose', null);

        $range = $employee->officialBusinessEntries()->sole();
        $this->assertTrue($range->logout_verified);
        $this->assertSame('Requested by the academic office.', $range->comments);
        $this->assertNull($range->departure_time);

        $page->set('data.purpose', 'Unsaved draft')->set('employeeId', $other->id)
            ->assertSet('data.purpose', null)->assertDontSee('Academic planning workshop');
        $page->fillForm([
            'purpose' => 'Deliver accreditation documents',
            'destination' => 'Regional Office',
            'is_partial_day' => true,
            'starts_on' => '2026-12-03',
            'departure_time' => '08:30',
            'arrival_time' => '11:00',
        ], 'entryForm')->call('saveEntry')->assertHasNoErrors()->assertSee('150 mins')->assertSee('8:30 AM');

        $partial = $other->officialBusinessEntries()->sole();
        $this->assertTrue($partial->is_partial_day);
        $this->assertSame('2026-12-03', $partial->ends_on->toDateString());
        $this->assertFalse($partial->logout_verified);
        $this->assertDatabaseCount('employee_official_business_entries', 2);
    }

    public function test_date_and_time_validation_and_cancel_preserve_the_selected_employee(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $page = Livewire::withQueryParams(['employee' => $employee->id])->test(OfficialBusiness::class);

        $page->fillForm([
            'purpose' => 'School coordination meeting',
            'destination' => 'Partner School',
            'starts_on' => '2026-12-03',
            'ends_on' => '2026-12-02',
        ], 'entryForm')->call('saveEntry')->assertHasErrors(['data.ends_on' => 'after_or_equal']);

        $page->set('data.is_partial_day', true)->call('saveEntry')
            ->assertHasErrors(['data.departure_time' => 'required', 'data.arrival_time' => 'required']);
        $page->set('data.departure_time', '10:00')->set('data.arrival_time', '09:00')
            ->call('saveEntry')->assertHasErrors(['data.arrival_time' => 'after']);

        $page->callAction(TestAction::make('clearEntry')->schemaComponent('entryActions', schema: 'content'))
            ->assertHasNoErrors()->assertSet('data.purpose', null)
            ->assertSet('employeeId', fn (int|string $id): bool => (int) $id === $employee->id);
        $this->assertDatabaseCount('employee_official_business_entries', 0);
    }

    public function test_hr_can_edit_and_delete_only_the_selected_employees_entries(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $other = $this->hire(['last_name' => 'Rivera']);
        $entry = $employee->officialBusinessEntries()->create([
            'purpose' => 'Pick up outreach supplies',
            'destination' => 'Community Office',
            'starts_on' => '2026-12-03',
            'is_partial_day' => true,
            'departure_time' => '09:00',
            'arrival_time' => '10:30',
        ]);
        $otherEntry = $other->officialBusinessEntries()->create([
            'purpose' => 'Visit partner campus',
            'destination' => 'East Campus',
            'starts_on' => '2026-12-01',
        ]);
        $this->assertSame('1 day', $otherEntry->durationLabel());

        $page = Livewire::withQueryParams(['employee' => $employee->id])->test(OfficialBusiness::class)
            ->assertCanSeeTableRecords([$entry])->assertCanNotSeeTableRecords([$otherEntry]);

        $page->callAction(TestAction::make('edit')->table($entry), data: [
            'destination' => 'District Office',
            'is_partial_day' => false,
            'ends_on' => '2026-12-04',
            'logout_verified' => true,
        ])->assertHasNoActionErrors();

        $entry->refresh();
        $this->assertSame('District Office', $entry->destination);
        $this->assertTrue($entry->logout_verified);
        $this->assertNull($entry->departure_time);
        $this->assertNull($entry->arrival_time);
        $this->assertSame('2 days', $entry->durationLabel());

        $page->callAction(TestAction::make('delete')->table($entry))->assertHasNoActionErrors();
        $this->assertSoftDeleted($entry);
        $this->assertModelExists($otherEntry);
        $this->assertDatabaseHas('audits', [
            'auditable_type' => EmployeeOfficialBusiness::class,
            'auditable_id' => $entry->id,
            'event' => 'deleted',
        ]);
    }

    public function test_official_business_requires_access_to_personal_data_and_hr_management(): void
    {
        $url = OfficialBusiness::getUrl(['employee' => $this->hire()->id]);
        $this->get($url)->assertRedirect('/admin/login');
        $this->actingAs($this->userWithRole('school_head'))->get($url)->assertForbidden();

        $staff = User::factory()->create();
        $staff->givePermissionTo(['hr.view', 'hr.manage']);
        $this->actingAs($staff)->get($url)->assertForbidden();
    }
}
