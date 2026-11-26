<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\LeaveRequest;

/**
 * HR (hr.view / hr.manage) sees and files leave for everyone; approvers (hr.approve_leave)
 * decide on others' requests; staff with hr.file_own_leave and a linked employee record
 * see and file only their own.
 */
class LeaveRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hr.view') || $user->can('hr.approve_leave') || $this->canFileOwn($user);
    }

    public function view(User $user, LeaveRequest $request): bool
    {
        return $user->can('hr.view') || $user->can('hr.approve_leave') || $this->isOwn($user, $request);
    }

    public function create(User $user): bool
    {
        return $user->can('hr.manage') || $this->canFileOwn($user);
    }

    public function update(User $user, LeaveRequest $request): bool
    {
        return false; // changes go through approve / reject / cancel
    }

    public function approve(User $user, LeaveRequest $request): bool
    {
        return $request->status === LeaveStatus::Pending
            && $user->can('hr.approve_leave')
            && ! $this->isOwn($user, $request); // nobody approves their own leave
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

    private function canFileOwn(User $user): bool
    {
        return $user->can('hr.file_own_leave') && $user->employee()->exists();
    }

    private function isOwn(User $user, LeaveRequest $request): bool
    {
        return $user->employee?->id === $request->employee_id;
    }
}
