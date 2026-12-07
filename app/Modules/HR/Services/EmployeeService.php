<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentContract;
use App\Support\NumberSequence;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    /**
     * Hire an employee: issue an employee number (EMP-<hire year>-0001) and create the first contract.
     *
     * @param  array<string, mixed>  $data  employee attributes (date_hired required)
     * @param  array<string, mixed>  $contract  position_id, employment_status, pay_basis, rate, ends_on?
     */
    public function hire(array $data, array $contract): Employee
    {
        return DB::transaction(function () use ($data, $contract) {
            $hired = Carbon::parse($data['date_hired']);

            $employee = new Employee(Arr::except($data, ['employee_no']));
            $employee->employee_no = sprintf('EMP-%d-%04d', $hired->year, NumberSequence::next('employee', $hired->year));
            $employee->employment_status = $contract['employment_status'];
            $employee->position_id = $contract['position_id'] ?? $employee->position_id;
            $employee->save();

            $this->addContract($employee, [...$contract, 'starts_on' => $contract['starts_on'] ?? $hired->toDateString()]);

            return $employee;
        });
    }

    /**
     * Add a contract (renewal, promotion, regularization, pay change). An open-ended or
     * overlapping earlier contract is closed the day before the new one starts.
     *
     * @param  array<string, mixed>  $data
     */
    public function addContract(Employee $employee, array $data): EmploymentContract
    {
        $starts = Carbon::parse($data['starts_on']);

        if (! empty($data['ends_on']) && Carbon::parse($data['ends_on'])->lt($starts)) {
            throw ValidationException::withMessages(['ends_on' => 'End date must be on or after the start date.']);
        }

        if ((float) $data['rate'] < 0) {
            throw ValidationException::withMessages(['rate' => 'Rate cannot be negative.']);
        }

        if ($employee->contracts()->whereDate('starts_on', '>=', $starts)->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'A contract already starts on or after this date.']);
        }

        return DB::transaction(function () use ($employee, $data, $starts) {
            $employee->contracts()
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $starts))
                ->get()
                ->each(fn (EmploymentContract $c) => $c->update(['ends_on' => $starts->copy()->subDay()]));

            $contract = $employee->contracts()->create(Arr::only($data, [
                'position_id', 'employment_status', 'starts_on', 'ends_on', 'pay_basis', 'rate', 'notes',
            ]));

            // The employee record mirrors the contract in force today.
            if ($starts->lte(now())) {
                $employee->update([
                    'employment_status' => $contract->employment_status,
                    'position_id' => $contract->position_id ?? $employee->position_id,
                ]);
            }

            return $contract;
        });
    }

    /** Resignation, termination or retirement: closes the contract and cancels later pending leave. */
    public function separate(Employee $employee, EmploymentStatus $status, CarbonInterface|string $date, ?string $reason = null): Employee
    {
        if ($status->isActive()) {
            throw ValidationException::withMessages(['employment_status' => 'Choose resigned, terminated or retired.']);
        }

        $date = Carbon::parse($date);

        return DB::transaction(function () use ($employee, $status, $date, $reason) {
            $employee->contracts()
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>', $date))
                ->whereDate('starts_on', '<=', $date)
                ->get()
                ->each(fn (EmploymentContract $c) => $c->update(['ends_on' => $date, 'notes' => trim(($c->notes ? "{$c->notes}; " : '').($reason ?? $status->getLabel()))]));

            $employee->leaveRequests()
                ->where('status', LeaveStatus::Pending)
                ->whereDate('starts_on', '>', $date)
                ->update(['status' => LeaveStatus::Cancelled, 'review_remarks' => 'Employee separated']);

            $employee->update(['employment_status' => $status, 'date_separated' => $date]);

            return $employee;
        });
    }
}
