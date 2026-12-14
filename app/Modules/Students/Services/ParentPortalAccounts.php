<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Models\Guardian;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class ParentPortalAccounts
{
    public function issueSetupLink(Guardian $guardian, string $username): string
    {
        $token = Str::random(48);

        try {
            DB::transaction(function () use ($guardian, $username, $token): void {
                $account = Guardian::query()->lockForUpdate()->findOrFail($guardian->id);
                if (! $account->portalStudents()->exists()) {
                    throw ValidationException::withMessages(['username' => 'Link this guardian to an active student before setting up portal access.']);
                }

                $account->forceFill([
                    'portal_username' => Str::lower(trim($username)),
                    'portal_password' => null,
                    'portal_enabled' => false,
                    'portal_setup_token_hash' => hash('sha256', $token),
                    'portal_setup_expires_at' => now()->addHours(48),
                ])->save();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'This username is already in use.']);
        }

        return route('parent-portal.setup-link', ['guardian' => $guardian->id, 'token' => $token]);
    }

    public function revoke(Guardian $guardian): void
    {
        DB::transaction(function () use ($guardian): void {
            Guardian::query()->lockForUpdate()->findOrFail($guardian->id)->forceFill([
                'portal_password' => null,
                'portal_enabled' => false,
                'portal_setup_token_hash' => null,
                'portal_setup_expires_at' => null,
            ])->save();
        }, attempts: 3);
    }

    public function canCompleteSetup(Guardian $guardian, string $proof): bool
    {
        return $guardian->portal_username !== null
            && $guardian->portal_setup_expires_at?->isFuture()
            && $guardian->portal_setup_token_hash !== null
            && hash_equals($guardian->portal_setup_token_hash, $proof)
            && $guardian->portalStudents()->exists();
    }

    public function completeSetup(int $guardianId, string $proof, #[SensitiveParameter] string $password): ?Guardian
    {
        return DB::transaction(function () use ($guardianId, $proof, $password): ?Guardian {
            $account = Guardian::query()->lockForUpdate()->find($guardianId);
            if ($account === null || ! $this->canCompleteSetup($account, $proof)) {
                return null;
            }

            $account->forceFill([
                'portal_password' => Hash::make($password),
                'portal_enabled' => true,
                'portal_setup_token_hash' => null,
                'portal_setup_expires_at' => null,
            ])->save();

            return $account;
        }, attempts: 3);
    }
}
