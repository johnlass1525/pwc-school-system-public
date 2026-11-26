<?php

namespace App\Modules\Students\Policies;

use App\Models\User;
use App\Modules\Students\Models\Guardian;

class GuardianPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.view');
    }

    public function view(User $user, Guardian $guardian): bool
    {
        return $user->can('students.view');
    }

    public function create(User $user): bool
    {
        return $user->can('students.create');
    }

    public function update(User $user, Guardian $guardian): bool
    {
        return $user->can('students.update');
    }

    public function delete(User $user, Guardian $guardian): bool
    {
        return $user->can('students.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('students.delete');
    }

    public function restore(User $user, Guardian $guardian): bool
    {
        return $user->can('students.delete');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('students.delete');
    }

    public function forceDelete(User $user, Guardian $guardian): bool
    {
        return false; // guardian records are never hard-deleted
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
