<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Filament\Pages\SecurityMaintenanceDtr;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceOperations;
use App\Modules\HR\Models\SecurityDutyHoliday;
use App\Modules\HR\Models\SecurityDutySchedule;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Models\SecurityOvertimeApproval;
use App\Modules\HR\Services\SecurityDutyService;
use App\Modules\HR\Services\SecurityMaintenanceImportService;
use App\Modules\HR\Services\SecurityMaintenancePunchService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class SecurityDutyWorkflowTest extends HrTestCase
{
    public function test_attendance_reports_include_audited_corrections_and_leave_original_punches_intact(): void
    {
        $person = $this->guard();
        $admin = $this->userWithRole('hr_officer');
        $this->actingAs($admin);
        $this->seedPunches($person, '2026-11-10 08:15:00', '2026-11-10 18:00:00');
        SecurityDutyHoliday::query()->create(['name' => 'Duty holiday fixture', 'starts_on' => '2026-11-09', 'ends_on' => '2026-11-11']);

        $this->get(SecurityMaintenanceDtr::getUrl(['report' => 'daily']))->assertOk()->assertSee('Daily Attendance');
        Livewire::test(SecurityMaintenanceOperations::class)
            ->set('personnelId', $person->id)->set('date', '2026-11-10')->assertSee('8:15:00 AM');
        app(SecurityMaintenancePunchService::class)->adjust($person, $admin, [
            'punched_at' => '2026-11-10 08:00:00', 'direction' => 'in', 'reason' => 'Verified sign-in sheet',
        ], 'legacy:17');

        $this->get(route('documents.security-maintenance-dtr', [
            'report' => 'range', 'designation' => 'guard', 'from' => '2026-11-10', 'through' => '2026-11-11', 'orientation' => 'landscape',
        ]))->assertOk()->assertSee(['Guard Attendance', 'Duty holiday fixture', 'Nov 10, 2026 8:00 AM', '10h 0m'])
            ->assertSee('size: landscape', escape: false);
        $this->assertDatabaseHas(SecurityMaintenanceImportService::PUNCH_TABLE, ['legacy_id' => 17, 'punched_at' => '2026-11-10 08:15:00']);
        $this->assertDatabaseHas('security_punch_adjustments', ['personnel_id' => $person->id, 'updated_by' => $admin->id, 'reason' => 'Verified sign-in sheet']);
        Livewire::test(SecurityMaintenanceOperations::class)->set('personnelId', $person->id)->set('date', '2026-11-10')
            ->callAction('addPunch', data: ['punched_at' => '2026-11-10 19:00:00', 'direction' => 'in', 'reason' => 'Verified return'])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('security_punch_adjustments', ['personnel_id' => $person->id, 'source' => null, 'reason' => 'Verified return']);
    }

    public function test_guard_computation_uses_effective_shifts_and_only_includes_approved_overtime(): void
    {
        $person = $this->guard();
        $admin = $this->userWithRole('hr_officer');
        $this->seedPunches($person, '2026-11-10 08:15:00', '2026-11-10 18:00:00');
        SecurityDutySchedule::query()->create([
            'name' => 'Regular duty', 'starts_at' => '08:00:00', 'ends_at' => '16:00:00', 'hourly_rate' => '100.00',
        ]);
        $service = app(SecurityDutyService::class);
        $day = CarbonImmutable::parse('2026-11-10');
        $rows = $service->cutoff($person, $day->startOfDay(), $day->endOfDay());
        $this->assertSame(15, $rows[0]['late']);
        $this->assertSame(465, $rows[0]['regular']);
        $this->assertSame(120, $rows[0]['computed_ot']);
        $this->assertSame('775.00', (string) $service->totals($rows)['total_pay']);
        $service->approve($person, $day, $rows[0]['pair'], $admin, 'Approved duty extension');
        $this->assertSame('200.00', SecurityOvertimeApproval::query()->sole()->amount);

        $this->actingAs($admin);
        $filters = ['designation' => 'guard', 'month' => '2026-11', 'cutoff' => 1, 'personnel_id' => $person->id];
        $this->get(route('documents.security-maintenance-dtr', ['report' => 'computation', ...$filters]))
            ->assertOk()->assertSee(['Regular duty', 'Approved OT pay 200.00', 'Total pay 975.00']);
        Livewire::withQueryParams(['report' => 'computation'])->test(SecurityMaintenanceDtr::class)
            ->set('month', '2026-11')->set('cutoff', 1)->set('orientation', 'portrait')
            ->assertSee(route('documents.security-maintenance-dtr', [
                'designation' => 'guard', 'month' => '2026-11', 'cutoff' => 1,
                'report' => 'computation', 'orientation' => 'portrait',
            ]));
        $this->get(route('documents.security-maintenance-dtr', ['report' => 'totals', ...$filters]))
            ->assertOk()->assertSee(['Guard Cutoff Totals', '975.00']);
        $this->get(route('documents.security-maintenance-approved-overtime', ['from' => '2026-11-01', 'through' => '2026-11-15']))
            ->assertOk()->assertSee(['Approved Guard Overtime', '200.00', 'Approved duty extension']);
        foreach (['schedules', 'holidays', 'overtime'] as $screen) {
            $this->get(SecurityMaintenanceOperations::getUrl(['screen' => $screen]))->assertOk();
        }
        $service->revert(SecurityOvertimeApproval::query()->sole());
        $rows = $service->cutoff($person, $day->startOfDay(), $day->endOfDay());
        $this->assertSame('775.00', (string) $service->totals($rows)['total_pay']);
    }

    public function test_personnel_schedules_close_the_previous_assignment_at_the_next_effective_date(): void
    {
        $person = $this->guard();
        $service = app(SecurityDutyService::class);
        $first = $service->assignSchedule($person, [
            'name' => 'Early', 'effective_from' => '2026-11-01', 'starts_at' => '06:00:00', 'ends_at' => '14:00:00',
        ]);
        $service->assignSchedule($person, [
            'name' => 'Graveyard', 'effective_from' => '2026-11-16', 'starts_at' => '22:00:00', 'ends_at' => '06:00:00',
            'graveyard' => true,
        ]);
        $this->assertSame('2026-11-15', $first->fresh()->effective_through->toDateString());
    }

    private function guard(): SecurityMaintenancePerson
    {
        return SecurityMaintenancePerson::query()->create([
            'personnel_no' => 'GUARD-TEST', 'first_name' => 'Test', 'last_name' => 'Guard Fixture',
            'designation' => 'guard', 'sex' => 'male', 'date_hired' => '2024-01-01',
        ]);
    }

    private function seedPunches(SecurityMaintenancePerson $person, string $in, string $out): void
    {
        DB::table(SecurityMaintenanceImportService::PUNCH_TABLE)->insert([
            ['legacy_id' => 17, 'security_maintenance_id' => $person->id, 'punched_at' => $in, 'direction' => 'in'],
            ['legacy_id' => 18, 'security_maintenance_id' => $person->id, 'punched_at' => $out, 'direction' => 'out'],
        ]);
    }
}
