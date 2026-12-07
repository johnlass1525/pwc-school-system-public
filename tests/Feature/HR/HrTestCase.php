<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\EmployeeService;
use Database\Seeders\HrSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class HrTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, HrSeeder::class]);
        Filament::setCurrentPanel('admin');
    }

    protected function userWithRole(string $role): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    protected function hire(array $overrides = [], array $contract = []): Employee
    {
        $position = Position::query()->firstOrCreate(['title' => 'Teacher I']);

        return app(EmployeeService::class)->hire([
            'last_name' => 'Santos', 'first_name' => 'Ana', 'sex' => 'female', 'date_hired' => '2024-06-03',
            ...$overrides,
        ], [
            'position_id' => $position->id,
            'employment_status' => EmploymentStatus::Regular,
            'pay_basis' => PayBasis::Monthly,
            'rate' => 25000,
            ...$contract,
        ]);
    }

    protected function leaveType(string $code): LeaveType
    {
        return LeaveType::query()->where('code', $code)->firstOrFail();
    }
}
