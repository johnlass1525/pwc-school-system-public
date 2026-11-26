<?php

namespace App\Modules\Accounts\Policies;

use App\Models\User;

/**
 * Managing login accounts needs accounts.manage (super admins pass every check).
 * Only a super admin may edit a super admin's account.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('accounts.manage');
    }

    public function view(User $user, User $account): bool
    {
        return $user->can('accounts.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('accounts.manage');
    }

    public function update(User $user, User $account): bool
    {
        return $user->can('accounts.manage') && ! $account->hasRole('super_admin');
    }

    /** Accounts are deactivated, not deleted, so audit entries keep their names. */
    public function delete(User $user, User $account): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
