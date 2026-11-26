<?php

namespace App\Modules\Students\Policies;

use App\Models\User;
use App\Modules\Students\Models\Student;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.view');
    }

    public function view(User $user, Student $student): bool
    {
        return $user->can('students.view');
    }

    public function create(User $user): bool
    {
        return $user->can('students.create');
    }

    public function update(User $user, Student $student): bool
    {
        return $user->can('students.update');
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->can('students.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('students.delete');
    }

    public function restore(User $user, Student $student): bool
    {
        return $user->can('students.delete');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('students.delete');
    }

    public function forceDelete(User $user, Student $student): bool
    {
        return false; // student records are never hard-deleted
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
