<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveCredit;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\LeaveType;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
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

    public function used(Employee $employee, LeaveType $type, int $year, LeaveStatus $status = LeaveStatus::Approved, ?int $exceptId = null): float
    {
        return (float) $employee->leaveRequests()
            ->where('leave_type_id', $type->id)
            ->where('status', $status)
            ->whereYear('starts_on', $year)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->sum('days');
    }

    /**
     * @return array{credits: ?float, used: float, pending: float, available: ?float}
     */
    public function balance(Employee $employee, LeaveType $type, int $year): array
    {
        $credits = $this->credits($employee, $type, $year);
        $used = $this->used($employee, $type, $year);
        $pending = $this->used($employee, $type, $year, LeaveStatus::Pending);

        return [
            'credits' => $credits,
            'used' => $used,
            'pending' => $pending,
            'available' => $credits === null ? null : round($credits - $used - $pending, 2),
        ];
    }

    /** @throws ValidationException */
    public function file(Employee $employee, LeaveType $type, string $startsOn, string $endsOn, bool $halfDay = false, ?string $reason = null, ?User $by = null): LeaveRequest
    {
        $start = Carbon::parse($startsOn);
        $end = Carbon::parse($endsOn);

        if (! $employee->employment_status->isActive()) {
            throw ValidationException::withMessages(['employee_id' => 'Employee is no longer active.']);
        }
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['ends_on' => 'End date must be on or after the start date.']);
        }
        if ($start->year !== $end->year) {
            throw ValidationException::withMessages(['ends_on' => 'File leave across two years as two requests.']);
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
            ->whereDate('starts_on', '<=', $end)
            ->whereDate('ends_on', '>=', $start)
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'Overlaps another pending or approved leave.']);
        }

        $available = $this->balance($employee, $type, $start->year)['available'];
        if ($available !== null && $days > $available) {
            throw ValidationException::withMessages(['leave_type_id' => "Only {$available} day(s) of {$type->name} available for {$start->year}; this request needs {$days}."]);
        }

        return $employee->leaveRequests()->create([
            'leave_type_id' => $type->id,
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'half_day' => $halfDay,
            'days' => $days,
            'reason' => $reason,
            'status' => LeaveStatus::Pending,
            'filed_by' => $by?->id,
        ]);
    }

    /** @throws ValidationException */
    public function approve(LeaveRequest $request, User $by, ?string $remarks = null): LeaveRequest
    {
        return DB::transaction(function () use ($request, $by, $remarks) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            $this->assertPending($request);

            $credits = $this->credits($request->employee, $request->leaveType, $request->starts_on->year);
            if ($credits !== null) {
                $used = $this->used($request->employee, $request->leaveType, $request->starts_on->year);
                if ((float) $request->days > $credits - $used) {
                    throw ValidationException::withMessages(['status' => 'Not enough leave credits left to approve this request.']);
                }
            }

            $request->update([
                'status' => LeaveStatus::Approved, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_remarks' => $remarks,
            ]);

            return $request;
        });
    }

    public function reject(LeaveRequest $request, User $by, string $remarks): LeaveRequest
    {
        $this->assertPending($request);

        $request->update([
            'status' => LeaveStatus::Rejected, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_remarks' => $remarks,
        ]);

        return $request;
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

    private function isWorkday(Carbon $day): bool
    {
        return in_array($day->isoWeekday(), config('hr.schedule.workdays'), true);
    }
}
