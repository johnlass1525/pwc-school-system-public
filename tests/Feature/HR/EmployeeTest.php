<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\EmployeeService;
use App\Modules\HR\Services\LeaveService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class EmployeeTest extends HrTestCase
{
    public function test_hiring_issues_employee_numbers_per_hire_year_and_creates_the_first_contract(): void
    {
        $a = $this->hire(['date_hired' => '2024-06-03']);
        $b = $this->hire(['date_hired' => '2024-08-01', 'first_name' => 'Ben']);
        $c = $this->hire(['date_hired' => '2026-01-05', 'first_name' => 'Cy']);

        $this->assertSame(['EMP-2024-0001', 'EMP-2024-0002', 'EMP-2026-0001'], [$a->employee_no, $b->employee_no, $c->employee_no]);

        $contract = $a->contracts()->sole();
        $this->assertSame('2024-06-03', $contract->starts_on->toDateString());
        $this->assertSame('25000.00', $contract->rate);
        $this->assertTrue($a->fresh()->currentContract->is($contract));
    }

    public function test_new_contract_closes_the_previous_one_and_updates_the_employee(): void
    {
        $employee = $this->hire([], ['employment_status' => EmploymentStatus::Probationary, 'rate' => 20000]);
        $senior = Position::query()->create(['title' => 'Teacher II']);

        app(EmployeeService::class)->addContract($employee, [
            'position_id' => $senior->id, 'employment_status' => EmploymentStatus::Regular,
            'starts_on' => '2025-06-01', 'pay_basis' => PayBasis::Monthly, 'rate' => 27000, 'notes' => 'Regularization',
        ]);

        $contracts = $employee->contracts()->orderBy('starts_on')->get();
        $this->assertSame('2025-05-31', $contracts[0]->ends_on->toDateString());
        $this->assertNull($contracts[1]->ends_on);

        $employee->refresh();
        $this->assertSame(EmploymentStatus::Regular, $employee->employment_status);
        $this->assertTrue($employee->position->is($senior));
        $this->assertSame('27000.00', $employee->currentContract->rate);
    }

    public function test_contract_cannot_start_before_an_existing_one(): void
    {
        $employee = $this->hire();

        $this->expectException(ValidationException::class);
        app(EmployeeService::class)->addContract($employee, [
            'employment_status' => EmploymentStatus::Regular, 'starts_on' => '2024-01-01', 'pay_basis' => PayBasis::Monthly, 'rate' => 1,
        ]);
    }

    public function test_separation_closes_the_contract_and_cancels_later_pending_leave(): void
    {
        $this->travelTo('2026-03-02');
        $employee = $this->hire();
        $leave = app(LeaveService::class)->file($employee, $this->leaveType('VL'), '2026-03-20', '2026-03-20');

        app(EmployeeService::class)->separate($employee, EmploymentStatus::Resigned, '2026-03-13', 'Moved abroad');

        $employee->refresh();
        $this->assertSame(EmploymentStatus::Resigned, $employee->employment_status);
        $this->assertSame('2026-03-13', $employee->date_separated->toDateString());
        $this->assertSame('2026-03-13', $employee->contracts()->sole()->ends_on->toDateString());
        $this->assertSame(LeaveStatus::Cancelled, $leave->fresh()->status);
        $this->assertFalse(Employee::query()->active()->whereKey($employee->id)->exists());
    }

    public function test_government_ids_are_encrypted_at_rest_and_kept_out_of_the_audit_log(): void
    {
        $employee = $this->hire(['tin' => '123-456-789-000', 'sss_no' => '34-1234567-8']);
        $employee->update(['tin' => '999-888-777-000', 'contact_no' => '09170000000']);

        $raw = DB::table('employees')->where('id', $employee->id)->first();
        $this->assertNotSame('999-888-777-000', $raw->tin);
        $this->assertStringNotContainsString('34-1234567-8', $raw->sss_no);
        $this->assertSame('999-888-777-000', $employee->fresh()->tin);

        $audits = Audit::query()->where('auditable_type', Employee::class)->get();
        $this->assertNotEmpty($audits);
        foreach ($audits as $audit) {
            $this->assertArrayNotHasKey('tin', $audit->new_values);
            $this->assertArrayNotHasKey('sss_no', $audit->new_values);
        }
    }

    public function test_hr_officer_hires_from_the_form(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $position = Position::query()->create(['title' => 'Cashier']);

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'last_name' => 'Reyes', 'first_name' => 'Joy', 'sex' => 'female', 'date_hired' => '2026-11-02',
                'tin' => '111-222-333-000',
                'contract' => ['position_id' => $position->id, 'employment_status' => 'probationary', 'pay_basis' => 'monthly', 'rate' => 18500],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->sole();
        $this->assertSame('EMP-2026-0001', $employee->employee_no);
        $this->assertSame('111-222-333-000', $employee->tin);
        $this->assertSame('18500.00', $employee->currentContract?->rate ?? $employee->contracts()->sole()->rate);
    }

    public function test_only_hr_sees_government_ids_and_pay(): void
    {
        $employee = $this->hire(['tin' => '123-456-789-000']);
        $url = EmployeeResource::getUrl('view', ['record' => $employee]);

        $this->actingAs($this->userWithRole('hr_officer'));
        $this->get($url.'?tab=government-ids::data::tab')->assertOk()->assertSee('123-456-789-000');

        $this->actingAs($this->userWithRole('school_head'));
        $this->get($url)->assertOk()->assertSee($employee->employee_no)->assertDontSee('123-456-789-000')->assertDontSee('25,000');

        $this->actingAs($this->userWithRole('teacher'));
        $this->get($url)->assertForbidden();
    }
}
