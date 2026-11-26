<?php

namespace App\Modules\Registrar\Policies;

use App\Models\User;
use App\Modules\Registrar\Models\Enrollment;

class EnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('registrar.view');
    }

    public function view(User $user, Enrollment $enrollment): bool
    {
        return $user->can('registrar.view');
    }

    public function create(User $user): bool
    {
        return $user->can('registrar.enroll');
    }

    public function update(User $user, Enrollment $enrollment): bool
    {
        return $user->can('registrar.enroll');
    }

    public function delete(User $user, Enrollment $enrollment): bool
    {
        return $user->can('registrar.enroll');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('registrar.enroll');
    }

    public function restore(User $user, Enrollment $enrollment): bool
    {
        return $user->can('registrar.enroll');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('registrar.enroll');
    }

    public function forceDelete(User $user, Enrollment $enrollment): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
