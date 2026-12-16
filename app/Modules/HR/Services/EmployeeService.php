<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentContract;
use App\Modules\Registrar\Models\SchoolYear;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    /**
     * Hire an employee with a supplied or generated ID and an optional first contract.
     *
     * @param  array<string, mixed>  $data  employee attributes (date_hired required)
     * @param  array<string, mixed>|null  $contract  position_id, employment_status, pay_basis, rate, ends_on?
     */
    public function hire(array $data, ?array $contract = null): Employee
    {
        Validator::validate($data, ['planned_contract_end' => ['nullable', 'date', 'after_or_equal:date_hired']]);

        return DB::transaction(function () use ($data, $contract) {
            $hired = Carbon::parse($data['date_hired']);

            $employeeNumber = $data['employee_no'] ?? null;
            if (is_string($employeeNumber)) {
                $employeeNumber = trim($employeeNumber);
            }

            if (blank($employeeNumber)) {
                Validator::validate($data, ['birthdate' => ['required', 'date', 'before_or_equal:today']], [
                    'birthdate.required' => 'Enter a birth date or provide an Employee ID.',
                ]);
                $employeeNumber = $this->generateEmployeeNumber($hired, Carbon::parse($data['birthdate']));
            }

            Validator::validate(['employee_no' => $employeeNumber], [
                'employee_no' => ['required', 'string', 'max:20', Rule::unique(Employee::class)],
            ], [
                'employee_no.unique' => 'This Employee ID is already in use. Enter a different ID.',
            ], ['employee_no' => 'employee ID']);

            $employee = new Employee([...EmployeeDropdownOptions::resolveLabels($data), 'employee_no' => $employeeNumber]);
            $this->validateSupervisor($employee);
            $employee->employment_status = $contract['employment_status'] ?? $employee->employment_status ?? EmploymentStatus::Probationary;
            $employee->position_id = $contract['position_id'] ?? $employee->position_id;
            $employee->save();

            if ($contract !== null) {
                $this->addContract($employee, [...$contract, 'starts_on' => $contract['starts_on'] ?? $hired->toDateString()]);
            }

            return $employee;
        });
    }

    private function generateEmployeeNumber(CarbonInterface $hired, CarbonInterface $birthdate): string
    {
        $hireDate = $hired->toDateString();
        $schoolYear = SchoolYear::query()
            ->where('starts_on', '<=', $hireDate)
            ->where('ends_on', '>=', $hireDate)
            ->latest('starts_on')
            ->first();

        return ($schoolYear?->starts_on ?? $hired)->format('y').'-'.$birthdate->format('dmy');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $competencyRevisions
     */
    public function updatePersonalData(Employee $employee, array $data, ?int $contractId, array $competencyRevisions = []): Employee
    {
        return DB::transaction(function () use ($employee, $data, $contractId, $competencyRevisions): Employee {
            $this->lockEmployee($employee);
            foreach ($employee->competencyRevisions() as $key => $revision) {
                if (array_key_exists($key, $data['personnel_details'] ?? []) && isset($competencyRevisions[$key])
                    && $revision !== $competencyRevisions[$key]) {
                    throw ValidationException::withMessages(["personnel_details.{$key}" => 'These records changed. Reopen the employee record before saving.']);
                }
            }

            if (array_key_exists('planned_contract_end', $data)) {
                if ($employee->contracts()->exists()) {
                    throw ValidationException::withMessages(['planned_contract_end' => 'A contract already exists. Reopen the employee profile to review its end date.']);
                }

                Validator::validate(
                    [...$data, 'date_hired' => $data['date_hired'] ?? $employee->date_hired?->toDateString()],
                    ['planned_contract_end' => ['nullable', 'date', 'after_or_equal:date_hired']],
                );
            }

            $hasContractEndInput = array_key_exists('current_contract_end', $data);
            $contractEnd = Arr::pull($data, 'current_contract_end');

            if (! $employee->employment_status->isActive()) {
                unset($data['employment_status']);
            }

            $employee->fill(EmployeeDropdownOptions::resolveLabels($data, $employee));
            $this->validateSupervisor($employee);
            $contractChanges = Arr::only($employee->getDirty(), ['position_id', 'employment_status']);
            $contract = $employee->currentContract;

            if (($hasContractEndInput || $contractChanges !== []) && $contract?->id !== $contractId) {
                throw ValidationException::withMessages(['position_id' => 'The current contract changed. Reopen the employee record and try again.']);
            }

            if ($contract !== null && $hasContractEndInput && $contractEnd !== $contract->ends_on?->toDateString()) {
                $endsOn = filled($contractEnd) ? Carbon::parse($contractEnd) : null;
                $this->validateContractEnd($contract, $endsOn);
                $contractChanges['ends_on'] = $endsOn;
            }

            if ($contract !== null && $contractChanges !== []) {
                $contract->update($contractChanges);
            }

            $employee->save();

            return $employee;
        }, attempts: 3);
    }

    private function validateSupervisor(Employee $employee): void
    {
        if (! $employee->isDirty('supervisor_id') || $employee->supervisor_id === null) {
            return;
        }

        $seen = [$employee->getKey() => true];
        $direct = true;
        for ($id = $employee->supervisor_id; $id !== null; $id = $supervisor->supervisor_id) {
            if (isset($seen[$id])) {
                throw ValidationException::withMessages(['supervisor_id' => 'Choose a supervisor outside this employee’s reporting chain.']);
            }

            $supervisor = Employee::withTrashed()->lockForUpdate()->find($id);
            if ($supervisor === null || ($direct && ($supervisor->trashed() || ! $supervisor->employment_status->isActive()))) {
                throw ValidationException::withMessages(['supervisor_id' => 'Choose an active employee as direct supervisor.']);
            }

            $seen[$id] = true;
            $direct = false;
        }
    }

    private function validateContractEnd(EmploymentContract $contract, ?CarbonInterface $endsOn): void
    {
        if ($endsOn?->lt($contract->starts_on)) {
            throw ValidationException::withMessages(['current_contract_end' => 'End date must be on or after the contract start date.']);
        }

        $overlaps = EmploymentContract::query()->where('employee_id', $contract->employee_id)
            ->whereDate('starts_on', '>', $contract->starts_on)
            ->when($endsOn !== null, fn ($query) => $query->whereDate('starts_on', '<=', $endsOn))
            ->exists();

        if ($overlaps) {
            throw ValidationException::withMessages(['current_contract_end' => 'End date must be before the next contract starts.']);
        }
    }

    private function lockEmployee(Employee $employee): void
    {
        $locked = Employee::withTrashed()->lockForUpdate()->findOrFail($employee->getKey());
        $employee->setRawAttributes($locked->getAttributes(), sync: true)->unsetRelations();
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

        if (filled($data['ends_on'] ?? null) && Carbon::parse($data['ends_on'])->lt($starts)) {
            throw ValidationException::withMessages(['ends_on' => 'End date must be on or after the contract start date.']);
        }

        if (! empty($data['ends_on']) && Carbon::parse($data['ends_on'])->lt($starts)) {
            throw ValidationException::withMessages(['ends_on' => 'End date must be on or after the start date.']);
        }

        if ((float) $data['rate'] < 0) {
            throw ValidationException::withMessages(['rate' => 'Rate cannot be negative.']);
        }

        return DB::transaction(function () use ($employee, $data, $starts) {
            $this->lockEmployee($employee);

            if ($employee->contracts()->whereDate('starts_on', '>=', $starts)->exists()) {
                throw ValidationException::withMessages(['starts_on' => 'A contract already starts on or after this date.']);
            }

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

    /**
     * Corrects a contract's dates and notes (e.g. a start date entered wrong, or to cover the months before it). It must
     * start on or after the hire date, after the contract before it and before the one after it (left open, it ends the
     * day before the next one starts); an earlier contract that would overlap is closed the day before. Anything else (position, pay) is a new contract.
     *
     * @param  array{starts_on: mixed, ends_on?: mixed, notes?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function correctContract(EmploymentContract $contract, array $data): EmploymentContract
    {
        $starts = Carbon::parse($data['starts_on'])->startOfDay();
        $ends = filled($data['ends_on'] ?? null) ? Carbon::parse($data['ends_on'])->startOfDay() : null;
        if ($ends?->lt($starts)) {
            throw ValidationException::withMessages(['ends_on' => 'End date must be on or after the contract start date.']);
        }

        return DB::transaction(function () use ($contract, $data, $starts, $ends) {
            $employee = $contract->employee;
            $this->lockEmployee($employee);
            $others = $employee->contracts()->whereKeyNot($contract->id)->orderBy('starts_on')->get();
            $before = $others->filter(fn (EmploymentContract $c) => $c->starts_on->lt($contract->starts_on));
            $next = $others->first(fn (EmploymentContract $c) => $c->starts_on->gte($contract->starts_on));

            if ($employee->date_hired && $starts->lt($employee->date_hired)) {
                throw ValidationException::withMessages(['starts_on' => 'A contract can\'t start before the hire date ('.$employee->date_hired->format('M j, Y').').']);
            }
            if (($previous = $before->last()) && $starts->lte($previous->starts_on)) {
                throw ValidationException::withMessages(['starts_on' => 'It must start after the contract before it ('.$previous->starts_on->format('M j, Y').').']);
            }
            if ($next && $starts->gte($next->starts_on)) {
                throw ValidationException::withMessages(['starts_on' => 'It must start before the next contract ('.$next->starts_on->format('M j, Y').').']);
            }
            // A contract followed by another can't be open-ended: it ends the day before the next one starts.
            $ends ??= $next?->starts_on->copy()->subDay();
            if ($next && $ends->gte($next->starts_on)) {
                throw ValidationException::withMessages(['ends_on' => 'It must end before the next contract starts ('.$next->starts_on->format('M j, Y').').']);
            }

            $before->filter(fn (EmploymentContract $c) => $c->ends_on === null || $c->ends_on->gte($starts))
                ->each(fn (EmploymentContract $c) => $c->update(['ends_on' => $starts->copy()->subDay()]));
            $contract->update(['starts_on' => $starts, 'ends_on' => $ends, 'notes' => $data['notes'] ?? null]);

            return $contract->refresh();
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
            $this->lockEmployee($employee);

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

    /** @param array<string, mixed> $data */
    public function rehire(Employee $employee, array $data): EmploymentContract
    {
        $starts = Carbon::parse($data['starts_on'])->startOfDay();

        return DB::transaction(function () use ($employee, $data, $starts): EmploymentContract {
            $this->lockEmployee($employee);
            if ($employee->trashed() || $employee->employment_status->isActive() || $employee->date_separated === null) {
                throw ValidationException::withMessages(['starts_on' => 'Select a separated employee with a recorded last day.']);
            }
            if ($starts->lte($employee->date_separated) || $starts->gt(today())) {
                throw ValidationException::withMessages(['starts_on' => 'Use an effective date after the last day and on or before today.']);
            }
            $status = $data['employment_status'] instanceof EmploymentStatus
                ? $data['employment_status']
                : EmploymentStatus::tryFrom((string) $data['employment_status']);
            if (! $status?->isActive()) {
                throw ValidationException::withMessages(['employment_status' => 'Choose an active employment tenure.']);
            }
            if (filled($data['ends_on'] ?? null) && Carbon::parse($data['ends_on'])->lt(today())) {
                throw ValidationException::withMessages(['ends_on' => 'The new contract must still be in effect today.']);
            }

            $separatedOn = $employee->date_separated;
            $separationStatus = $employee->employment_status;
            $contract = $this->addContract($employee, $data);
            $employee->rehires()->create([
                'employment_contract_id' => $contract->id, 'separated_on' => $separatedOn,
                'rehired_on' => $starts, 'separation_status' => $separationStatus,
            ]);
            $employee->update(['date_separated' => null]);

            return $contract;
        }, attempts: 3);
    }
}
