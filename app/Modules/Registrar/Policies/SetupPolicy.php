<?php

namespace App\Modules\Registrar\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Registrar reference data: school years, terms, grade levels, programs,
 * subjects, curriculum and sections. Viewing needs registrar.view; changes need registrar.setup.
 */
class SetupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('registrar.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can('registrar.view');
    }

    public function create(User $user): bool
    {
        return $user->can('registrar.setup');
    }

    public function update(User $user, Model $record): bool
    {
        return $user->can('registrar.setup');
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->can('registrar.setup');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('registrar.setup');
    }

    public function restore(User $user, Model $record): bool
    {
        return $user->can('registrar.setup');
    }

    public function restoreAny(User $user): bool
    {
        return $user->can('registrar.setup');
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
