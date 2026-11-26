<?php

namespace App\Modules\Registrar\Policies;

use App\Models\User;
use App\Modules\Registrar\Models\DocumentIssuance;

/** Issued documents are a permanent log: they can be listed and reprinted, never edited or deleted. */
class DocumentIssuancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('registrar.documents');
    }

    public function view(User $user, DocumentIssuance $issuance): bool
    {
        return $user->can('registrar.documents');
    }

    public function create(User $user): bool
    {
        return $user->can('registrar.documents');
    }

    public function update(User $user, DocumentIssuance $issuance): bool
    {
        return false;
    }

    public function delete(User $user, DocumentIssuance $issuance): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
