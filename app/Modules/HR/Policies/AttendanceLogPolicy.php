<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Models\AttendanceLog;

class AttendanceLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hr.view') || $user->can('hr.attendance');
    }

    public function view(User $user, AttendanceLog $log): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('hr.attendance');
    }

    public function update(User $user, AttendanceLog $log): bool
    {
        return $user->can('hr.attendance');
    }

    public function delete(User $user, AttendanceLog $log): bool
    {
        return $user->can('hr.attendance');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('hr.attendance');
    }
}
