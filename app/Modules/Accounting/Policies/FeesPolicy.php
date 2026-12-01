<?php

namespace App\Modules\Accounting\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Fees & Assessment records. Viewing needs fees.view; changes need the permission in $change
 * (fees.setup for fee maintenance, fees.adjust for adjustments). Records are never force-deleted.
 */
class FeesPolicy
{
    protected string $change = 'fees.setup';

    public function viewAny(User $user): bool
    {
        return $user->can('fees.view');
    }

    public function view(User $user, Model $record): bool
    {
        return $user->can('fees.view');
    }

    public function create(User $user): bool
    {
        return $user->can($this->change);
    }

    public function update(User $user, Model $record): bool
    {
        return $user->can($this->change);
    }

    public function delete(User $user, Model $record): bool
    {
        return $user->can($this->change);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can($this->change);
    }

    public function restore(User $user, Model $record): bool
    {
        return $user->can($this->change);
    }

    public function restoreAny(User $user): bool
    {
        return $user->can($this->change);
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
