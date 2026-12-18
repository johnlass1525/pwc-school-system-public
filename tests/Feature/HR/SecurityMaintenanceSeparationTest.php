<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\BiometricEnrollmentService;
use Illuminate\Support\Facades\DB;

class SecurityMaintenanceSeparationTest extends HrTestCase
{
    public function test_transfer_and_rollback_preserve_original_personnel_enrollment_and_dtr(): void
    {
        $migration = require database_path('migrations/hr/2026_12_31_600000_separate_security_maintenance_personnel.php');
        $migration->down();

        $staff = Employee::factory()->create();
        $guard = Employee::factory()->create(['last_name' => 'Guardfixture']);
        DB::table('employees')->where('id', $guard->id)->update([
            'security_maintenance_type' => 'guard',
            'legacy_guard_id' => 'LEGACY-GUARD',
        ]);
        $service = app(BiometricEnrollmentService::class);
        $service->assignCard($guard, '0000567892');
        $enrollment = $service->enrollmentFor($guard);
        $enrollment->fill(['fingerprint' => 'test-template'])->save();
        DB::table('legacy_security_maintenance_punches')->insert([
            'legacy_id' => 150,
            'employee_id' => $guard->id,
            'direction' => 'in',
            'punched_at' => '2026-11-20 08:00:00',
        ]);
        $enrollment->punches()->create([
            'work_date' => '2026-11-20',
            'punched_at' => '2026-11-20 08:00:00',
            'direction' => 'in',
        ]);

        $migration->up();

        $this->assertDatabaseMissing('employees', ['id' => $guard->id]);
        $this->assertDatabaseHas('employees', ['id' => $staff->id]);
        $person = SecurityMaintenancePerson::query()->findOrFail($guard->id);
        $this->assertSame('LEGACY-GUARD', $person->legacy_guard_id);
        $movedEnrollment = BiometricEnrollment::query()->findOrFail($enrollment->id);
        $this->assertNull($movedEnrollment->employee_id);
        $this->assertTrue($movedEnrollment->person()->is($person));
        $this->assertSame('0000567892', $movedEnrollment->card_number);
        $this->assertSame('test-template', $movedEnrollment->fingerprint);
        $this->assertSame(1, $movedEnrollment->punches()->count());
        $this->assertDatabaseHas('legacy_security_maintenance_punches', [
            'legacy_id' => 150, 'employee_id' => null, 'security_maintenance_id' => $person->id,
        ]);

        $migration->down();

        $this->assertTrue(Employee::query()->whereKey($guard->id)->exists());
        $this->assertSame($guard->id, $enrollment->fresh()->employee_id);
        $this->assertDatabaseHas('legacy_security_maintenance_punches', [
            'legacy_id' => 150, 'employee_id' => $guard->id,
        ]);
    }
}
