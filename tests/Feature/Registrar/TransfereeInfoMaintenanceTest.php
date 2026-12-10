<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Filament\Pages\TransfereeInfoMaintenance;
use App\Modules\Registrar\Models\TransfereeInfo;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentRecordChange;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Registrar > Transferee Info Maintenance: transferees' previous school and transfer credentials. */
class TransfereeInfoMaintenanceTest extends RegistrarTestCase
{
    public function test_records_a_transferees_transfer_details(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $transferee = Student::factory()->create(['last_name' => 'Cruz', 'first_name' => 'Juan', 'entry_status' => EntryStatus::Transferee,
            'last_school' => 'Rizal College', 'last_school_year' => '2024-2025', 'previous_course' => 'BSCS']);
        Student::factory()->create(['last_name' => 'Newbie', 'entry_status' => EntryStatus::New]);

        Livewire::test(TransfereeInfoMaintenance::class)
            ->assertCanSeeTableRecords([$transferee])
            ->assertSee(['Rizal College', '2024-2025', 'BSCS', 'Lacking: Honorable dismissal, TOR / Form 137'])
            ->assertDontSee('Newbie')
            ->callAction(TestAction::make('edit')->table($transferee), [
                'school_address' => 'Davao City',
                'last_year_level' => '2nd Year',
                'transfer_reason' => 'Family moved',
                'honorable_dismissal_on' => '2026-06-10',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Transferee info saved')
            ->assertSee(['Davao City', 'Lacking: TOR / Form 137'])
            ->filterTable('credentials', 'complete')
            ->assertCanNotSeeTableRecords([$transferee]);

        $info = TransfereeInfo::query()->sole();
        $this->assertSame('2nd Year', $info->last_year_level);
        $this->assertSame('2026-06-10', $info->honorable_dismissal_on->toDateString());
        $this->assertSame(0, StudentRecordChange::query()->count());

        // Changing the school record needs a reason and is logged as a critical information change.
        Livewire::test(TransfereeInfoMaintenance::class)
            ->callAction(TestAction::make('edit')->table($transferee), ['last_school' => 'Rizal Technological College'])
            ->assertHasActionErrors(['reason' => 'required']);
        $this->assertSame('Rizal College', $transferee->fresh()->last_school);

        Livewire::test(TransfereeInfoMaintenance::class)
            ->callAction(TestAction::make('edit')->table($transferee), ['last_school' => 'Rizal Technological College',
                'records_received_on' => '2026-06-15', 'reason' => 'Name on the transfer credentials'])
            ->assertHasNoActionErrors()
            ->assertSee('Complete');

        $transferee->refresh();
        $this->assertSame('Rizal Technological College', $transferee->last_school);
        $this->assertSame('2024-2025', $transferee->last_school_year);
        $this->assertSame(EntryStatus::Transferee, $transferee->entry_status);
        $this->assertSame(1, StudentRecordChange::query()->count());
    }

    public function test_viewers_cannot_edit(): void
    {
        $transferee = Student::factory()->create(['entry_status' => EntryStatus::Transferee]);
        $this->actingAs($this->userWithRole('school_head'));

        Livewire::test(TransfereeInfoMaintenance::class)
            ->assertCanSeeTableRecords([$transferee])
            ->assertActionHidden(TestAction::make('edit')->table($transferee));
    }
}
