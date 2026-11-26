<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Departments, positions and leave types: view with hr.view, change with hr.manage. */
class HrSetupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hr.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can('hr.view');
    }

    public function create(User $user): bool
    {
        return $user->can('hr.manage');
    }

    public function update(User $user, Model $record): bool
    {
        return $user->can('hr.manage');
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->can('hr.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('hr.manage');
    }

    public function restore(User $user, Model $record): bool
    {
        return $user->can('hr.manage');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('hr.manage');
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
