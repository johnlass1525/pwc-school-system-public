<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveCredit;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Policies\LeaveRequestPolicy;
use Carbon\CarbonPeriod;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave balances and the file → approve / reject / cancel workflow.
 * Days are counted on working days only (config hr.schedule.workdays).
 */
class LeaveService
{
    public function countDays(Carbon|string $start, Carbon|string $end, bool $halfDay = false): float
    {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();

        if ($halfDay) {
            return $this->isWorkday($start) ? 0.5 : 0.0;
        }

        $days = 0;
        foreach (CarbonPeriod::create($start, $end) as $day) {
            $days += $this->isWorkday($day) ? 1 : 0;
        }

        return (float) $days;
    }

    /** Credits for the year: the employee's override, else the type's annual credits. Null = unlimited. */
    public function credits(Employee $employee, LeaveType $type, int $year): ?float
    {
        $override = LeaveCredit::query()
            ->where(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year])
            ->value('credits');

        if ($override !== null) {
            return (float) $override;
        }

        return $type->isUnlimited() ? null : (float) $type->annual_credits;
    }

    /** @param array{credits: float|numeric-string, remarks?: ?string} $attributes */
    public function setCredits(Employee $employee, LeaveType $type, int $year, array $attributes): void
    {
        DB::transaction(function () use ($employee, $type, $year, $attributes): void {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);
            $this->assertLeaveTypeAvailable($employee, $type);
            if ($type->isUnlimited()) {
                throw ValidationException::withMessages(['leave_type_id' => 'Choose a leave type with annual credits.']);
            }

            LeaveCredit::query()->updateOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
                $attributes,
            );
        });
    }

    public function used(Employee $employee, LeaveType $type, int $year, LeaveStatus $status = LeaveStatus::Approved, ?int $exceptId = null): float
    {
        $start = LeaveInterval::startsOn($year)->toDateString();
        $nextStart = LeaveInterval::startsOn($year + 1)->toDateString();
        $requests = $employee->leaveRequests()
            ->where('leave_type_id', $type->id)
            ->where('status', $status)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId));

        $withinInterval = (clone $requests)->where('starts_on', '>=', $start)->where('ends_on', '<', $nextStart)->sum('days');

        $spanningIntervals = $requests->where('starts_on', '<', $nextStart)->where('ends_on', '>=', $start)
            ->where(fn ($query) => $query->where('starts_on', '<', $start)->orWhere('ends_on', '>=', $nextStart))
            ->get(['starts_on', 'ends_on', 'days'])
            ->sum(fn (LeaveRequest $request): float => $this->daysInInterval($request, $year));

        return (float) $withinInterval + $spanningIntervals;
    }

    /**
     * @return array{credits: ?float, used: float, pending: float, available: ?float}
     */
    public function balance(Employee $employee, LeaveType $type, int $year, ?int $exceptPendingId = null): array
    {
        $credits = $this->credits($employee, $type, $year);
        $used = $this->used($employee, $type, $year);
        $pending = $this->used($employee, $type, $year, LeaveStatus::Pending, $exceptPendingId);

        return $this->calculateBalance($credits, $used, $pending);
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @param  Collection<int, LeaveType>  $types
     * @return array<int, array<int, array{credits: ?float, used: float, pending: float, available: ?float}>>
     */
    public function balancesForEmployees(Collection $employees, Collection $types, int $year): array
    {
        $employeeIds = $employees->pluck('id')->all();
        $typeIds = $types->pluck('id')->all();
        if ($employeeIds === [] || $typeIds === []) {
            return [];
        }

        $overrides = LeaveCredit::query()->where('year', $year)
            ->whereIn('employee_id', $employeeIds)->whereIn('leave_type_id', $typeIds)
            ->get()->groupBy('employee_id')->map(fn (Collection $credits): Collection => $credits->pluck('credits', 'leave_type_id'));
        $requests = LeaveRequest::query()
            ->whereIn('employee_id', $employeeIds)->whereIn('leave_type_id', $typeIds)
            ->whereIn('status', [LeaveStatus::Approved, LeaveStatus::Pending])
            ->where('starts_on', '<', LeaveInterval::startsOn($year + 1)->toDateString())
            ->where('ends_on', '>=', LeaveInterval::startsOn($year)->toDateString())
            ->lazyById();

        $usage = [];
        foreach ($requests as $request) {
            $status = $request->status->value;
            $usage[$request->employee_id][$request->leave_type_id][$status] =
                ($usage[$request->employee_id][$request->leave_type_id][$status] ?? 0.0) + $this->daysInInterval($request, $year);
        }

        $balances = [];
        foreach ($employees as $employee) {
            foreach ($types as $type) {
                if (! $type->isAvailableTo($employee)) {
                    continue;
                }

                $value = $overrides[$employee->id][$type->id] ?? $type->annual_credits;
                $credits = $value === null ? null : (float) $value;
                $used = $usage[$employee->id][$type->id][LeaveStatus::Approved->value] ?? 0.0;
                $pending = $usage[$employee->id][$type->id][LeaveStatus::Pending->value] ?? 0.0;
                $balances[$employee->id][$type->id] = $this->calculateBalance($credits, $used, $pending);
            }
        }

        return $balances;
    }

    /** @return array{credits: ?float, used: float, pending: float, available: ?float} */
    private function calculateBalance(?float $credits, float $used, float $pending): array
    {
        return [
            'credits' => $credits,
            'used' => $used,
            'pending' => $pending,
            'available' => $credits === null ? null : round($credits - $used - $pending, 2),
        ];
    }

    /**
     * @param  array{leave_address?: ?string, leave_phone?: ?string, leave_mobile?: ?string}  $contact
     *
     * @throws ValidationException
     */
    public function file(Employee $employee, LeaveType $type, string $startsOn, string $endsOn, bool $halfDay = false, ?string $reason = null, ?User $by = null, array $contact = []): LeaveRequest
    {
        return DB::transaction(function () use ($employee, $type, $startsOn, $endsOn, $halfDay, $reason, $by, $contact): LeaveRequest {
            $employee = Employee::query()->lockForUpdate()->findOrFail($employee->id);

            return $employee->leaveRequests()->create([
                ...$this->leaveDetails($employee, $type, $startsOn, $endsOn, $halfDay, $reason),
                ...Arr::only($contact, ['leave_address', 'leave_phone', 'leave_mobile']),
                'status' => LeaveStatus::Pending,
                'filed_by' => $by?->id,
            ]);
        });
    }

    public function amendPending(LeaveRequest $request, LeaveType $type, string $startsOn, string $endsOn, bool $halfDay, ?string $reason): void
    {
        DB::transaction(function () use ($request, $type, $startsOn, $endsOn, $halfDay, $reason): void {
            $employee = Employee::query()->lockForUpdate()->findOrFail($request->employee_id);
            $current = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            $this->assertPending($current);
            $current->update($this->leaveDetails($employee, $type, $startsOn, $endsOn, $halfDay, $reason, exceptId: $current->id));
        });
    }

    /** @return array{leave_type_id: int, starts_on: string, ends_on: string, half_day: bool, days: float, reason: ?string} */
    private function leaveDetails(Employee $employee, LeaveType $type, string $startsOn, string $endsOn, bool $halfDay, ?string $reason, ?int $exceptId = null): array
    {
        $start = Carbon::parse($startsOn);
        $end = Carbon::parse($endsOn);

        $this->assertEligibleForLeave($employee);
        $this->assertLeaveTypeAvailable($employee, $type);
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['ends_on' => 'End date must be on or after the start date.']);
        }
        $year = LeaveInterval::yearFor($start);
        if ($year !== LeaveInterval::yearFor($end)) {
            throw ValidationException::withMessages(['ends_on' => 'File separate applications for leave before and after the June 1 reset.']);
        }
        if ($halfDay && ! $start->isSameDay($end)) {
            throw ValidationException::withMessages(['half_day' => 'A half day must start and end on the same date.']);
        }

        $days = $this->countDays($start, $end, $halfDay);
        if ($days <= 0) {
            throw ValidationException::withMessages(['starts_on' => 'The dates fall on non-working days.']);
        }

        $overlap = $employee->leaveRequests()
            ->whereIn('status', [LeaveStatus::Pending, LeaveStatus::Approved])
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->whereDate('starts_on', '<=', $end)
            ->whereDate('ends_on', '>=', $start)
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'Overlaps another pending or approved leave.']);
        }

        $available = $this->balance($employee, $type, $year, exceptPendingId: $exceptId)['available'];
        if ($available !== null && $days > $available) {
            $interval = LeaveInterval::label($year);
            throw ValidationException::withMessages(['leave_type_id' => "Only {$available} day(s) of {$type->name} available for {$interval}. This application needs {$days}."]);
        }

        return [
            'leave_type_id' => $type->id,
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'half_day' => $halfDay,
            'days' => $days,
            'reason' => $reason,
        ];
    }

    /** @throws ValidationException */
    public function approve(LeaveRequest $request, User $by, ?string $remarks = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $by, $remarks) {
            $employee = Employee::withTrashed()->lockForUpdate()->findOrFail($request->employee_id);
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            $this->authorizeReviewer($by);
            $this->assertPending($request);
            $this->assertEligibleForLeave($employee);
            $this->assertLeaveTypeAvailable($employee, $request->leaveType);

            $startYear = LeaveInterval::yearFor($request->starts_on);
            $endYear = LeaveInterval::yearFor($request->ends_on);
            for ($year = $startYear; $year <= $endYear; $year++) {
                $credits = $this->credits($employee, $request->leaveType, $year);
                $days = $this->daysInInterval($request, $year);
                if ($credits !== null && $days > 0) {
                    $used = $this->used($employee, $request->leaveType, $year);
                    if ($days > $credits - $used) {
                        $interval = LeaveInterval::label($year);
                        throw ValidationException::withMessages(['status' => "Not enough leave credits for {$interval} to approve this application."]);
                    }
                }
            }

            $request->update([
                'status' => LeaveStatus::Approved, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_remarks' => $remarks,
            ]);

            return $request;
        });
    }

    /** Applications saved before the June reset may cover dates in two leave years. */
    private function daysInInterval(LeaveRequest $request, int $year): float
    {
        $start = LeaveInterval::startsOn($year);
        $nextStart = LeaveInterval::startsOn($year + 1);
        if ($request->starts_on->gte($start) && $request->ends_on->lt($nextStart)) {
            return (float) $request->days;
        }

        $daysBefore = $request->starts_on->lt($start)
            ? $this->countDays($request->starts_on, $start->copy()->subDay())
            : 0.0;
        if ($request->ends_on->lt($nextStart)) {
            return max(0.0, (float) $request->days - $daysBefore);
        }

        $daysThrough = $this->countDays($request->starts_on, $nextStart->subDay());

        return max(0.0, min((float) $request->days, $daysThrough) - $daysBefore);
    }

    public function reject(LeaveRequest $request, User $by, string $remarks): LeaveRequest
    {
        return DB::transaction(function () use ($request, $by, $remarks): LeaveRequest {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            $this->authorizeReviewer($by);
            $this->assertPending($request);

            $request->update([
                'status' => LeaveStatus::Rejected, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_remarks' => $remarks,
            ]);

            return $request;
        });
    }

    public function cancel(LeaveRequest $request, User $by, ?string $remarks = null): LeaveRequest
    {
        if (! in_array($request->status, [LeaveStatus::Pending, LeaveStatus::Approved], true)) {
            throw ValidationException::withMessages(['status' => "A {$request->status->getLabel()} request can't be cancelled."]);
        }

        $request->update([
            'status' => LeaveStatus::Cancelled, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_remarks' => $remarks,
        ]);

        return $request;
    }

    private function assertPending(LeaveRequest $request): void
    {
        if ($request->status !== LeaveStatus::Pending) {
            throw ValidationException::withMessages(['status' => "Request is already {$request->status->getLabel()}."]);
        }
    }

    private function authorizeReviewer(User $reviewer): void
    {
        $reviewer->load('employee.position');
        abort_unless(LeaveRequestPolicy::canReviewApplications($reviewer), 403);
    }

    private function assertEligibleForLeave(Employee $employee): void
    {
        if ($employee->isEligibleForLeave()) {
            return;
        }

        $message = $employee->employment_status === EmploymentStatus::Probationary
            ? 'Probationary employees cannot apply for or use leave.'
            : 'Employee is no longer active.';

        throw ValidationException::withMessages(['employee_id' => $message]);
    }

    private function assertLeaveTypeAvailable(Employee $employee, LeaveType $type): void
    {
        if (! $type->isAvailableTo($employee)) {
            throw ValidationException::withMessages(['leave_type_id' => 'This leave type is unavailable for the selected employee.']);
        }
    }

    private function isWorkday(Carbon $day): bool
    {
        return in_array($day->isoWeekday(), config('hr.schedule.workdays'), true);
    }
}
