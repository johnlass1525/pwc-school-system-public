<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\LeaveRequest;
use Illuminate\Support\Str;

/**
 * HR can file on behalf of eligible employees. Staff can view their own applications
 * and file when eligible. Approvers can review pending requests, including their own.
 */
class LeaveRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hr.view') || $user->can('hr.approve_leave')
            || ($user->can('hr.file_own_leave') && $user->employee()->exists());
    }

    public function view(User $user, LeaveRequest $request): bool
    {
        return $user->can('hr.view') || $user->can('hr.approve_leave') || $this->isOwn($user, $request);
    }

    public function create(User $user): bool
    {
        return $user->can('hr.manage') || ($user->can('hr.file_own_leave') && $user->employee?->isEligibleForLeave());
    }

    public function update(User $user, LeaveRequest $request): bool
    {
        return false;
    }

    public function amend(User $user, LeaveRequest $request): bool
    {
        return $user->can('hr.manage') && $request->status === LeaveStatus::Pending && $request->employee->isEligibleForLeave();
    }

    public function approve(User $user, LeaveRequest $request): bool
    {
        return $this->reject($user, $request) && $request->employee->isEligibleForLeave()
            && $request->leaveType->isAvailableTo($request->employee);
    }

    public function reject(User $user, LeaveRequest $request): bool
    {
        return $request->status === LeaveStatus::Pending && self::canReviewApplications($user);
    }

    public static function canReviewApplications(?User $user): bool
    {
        return $user?->can('hr.approve_leave') && self::hasActiveHrdPosition($user);
    }

    public static function hasActiveHrdPosition(User $user): bool
    {
        $employee = $user->employee;
        if (! $employee?->employment_status?->isActive()) {
            return false;
        }

        $title = Str::lower(Str::squish($employee->position?->title ?? ''));

        return in_array($title, array_map(Str::lower(...), config('hr.leave_approver_positions', [])), true);
    }

    public function cancel(User $user, LeaveRequest $request): bool
    {
        if ($user->can('hr.manage')) {
            return in_array($request->status, [LeaveStatus::Pending, LeaveStatus::Approved], true);
        }

        return $request->status === LeaveStatus::Pending && $this->isOwn($user, $request);
    }

    public function delete(User $user, LeaveRequest $request): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function isOwn(User $user, LeaveRequest $request): bool
    {
        return $user->employee?->id === $request->employee_id;
    }
}
