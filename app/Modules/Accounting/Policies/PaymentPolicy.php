<?php

namespace App\Modules\Accounting\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Official receipts are taken on the Payment page and never edited or deleted; they can only be cancelled. */
class PaymentPolicy extends FeesPolicy
{
    protected string $change = 'fees.collect';

    public function update(User $user, Model $record): bool
    {
        return false;
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
