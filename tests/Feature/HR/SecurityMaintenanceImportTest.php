<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\SecurityMaintenanceImportService;
use Illuminate\Support\Facades\DB;

class SecurityMaintenanceImportTest extends HrTestCase
{
    public function test_legacy_profiles_and_punches_are_repeatable_and_available_to_the_dtr(): void
    {
        $service = app(SecurityMaintenanceImportService::class);
        $profile = [
            'gm_id' => 'GM-001', 'gm_name' => 'Dela Cruz, Alex Martin', 'gm_type' => 'Guard',
            'gm_gender' => 'Male', 'status' => 1, 'created_at' => '2026-12-31 12:00:00',
        ];
        $punches = [
            ['inout_id' => 101, 'inout_all' => '2025-12-15 20:00:00', 'log_type' => 'in'],
            ['inout_id' => 102, 'inout_all' => '2025-12-16 08:00:00', 'log_type' => 'out'],
            ['inout_id' => 103, 'inout_all' => '2025-12-15 21:00:00', 'log_type' => ''],
        ];

        $preview = $service->import($profile, $punches, '', dryRun: true);
        $this->assertSame(1, $preview['created']);
        $this->assertSame(3, $preview['punches']);
        $this->assertSame(1, $preview['unclassified']);
        $this->assertDatabaseCount('employees', 0);
        $service->import($profile, $punches, '', dryRun: false);
        $employee = SecurityMaintenancePerson::query()->where('personnel_no', 'GM-001')->sole();
        $this->assertSame(SecurityMaintenanceType::Guard, $employee->designation);
        $this->assertSame('Dela Cruz, Alex Martin', $employee->full_name);
        $this->assertSame('2025-12-15', $employee->date_hired->toDateString());
        $employee->update(['first_name' => 'Alexander', 'personnel_no' => 'CORRECTED-01']);

        $punches[1]['inout_all'] = '2025-12-16 09:00:00';
        $result = $service->import($profile, $punches, '', dryRun: false);
        $this->assertSame(1, $result['matched']);
        $this->assertSame('Alexander', $employee->fresh()->first_name);
        $this->assertDatabaseCount('employees', 0);
        $this->assertDatabaseCount('security_maintenance_personnel', 1);
        $this->assertDatabaseCount(SecurityMaintenanceImportService::PUNCH_TABLE, 3);
        $this->assertDatabaseCount('biometric_enrollments', 0);
        $snapshot = DB::table(SecurityMaintenanceImportService::PUNCH_TABLE)->orderBy('legacy_id')->get()->toArray();
        $this->travel(1)->days();
        $service->import($profile, $punches, '', dryRun: false);
        $this->assertEquals($snapshot, DB::table(SecurityMaintenanceImportService::PUNCH_TABLE)->orderBy('legacy_id')->get()->toArray());

        $this->actingAs($this->userWithRole('hr_officer'))->get(route('documents.security-maintenance-dtr', [
            'designation' => 'guard', 'personnel_id' => $employee->id, 'month' => '2025-12', 'cutoff' => 1,
        ]))->assertOk()->assertSee(['Dela Cruz, Alexander', 'Dec 16, 2025 9:00 AM', '13.00', 'Unclassified legacy punch']);
    }

    public function test_guard_and_employee_can_have_the_same_visible_id(): void
    {
        $employee = $this->hire(['employee_no' => 'GM-002']);
        $result = app(SecurityMaintenanceImportService::class)->import([
            'gm_id' => 'GM-002', 'gm_name' => 'Person, Different', 'gm_type' => 'Maintenance',
            'gm_gender' => 'Female', 'status' => 1, 'created_at' => '2025-12-31 12:00:00',
        ], [], '', dryRun: false);

        $this->assertSame(1, $result['created']);
        $this->assertSame('GM-002', $employee->fresh()->employee_no);
        $this->assertDatabaseHas('security_maintenance_personnel', ['personnel_no' => 'GM-002', 'designation' => 'maintenance']);
    }
}
