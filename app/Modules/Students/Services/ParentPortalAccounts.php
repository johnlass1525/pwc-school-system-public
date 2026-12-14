<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class ParentPortalAccounts
{
    /**
     * @param  array<string, mixed>  $profile
     * @param  array<array{student_id: int|string, relationship: string}>  $students
     */
    public function registerGuardian(#[SensitiveParameter] array $profile, string $username, array $students): string
    {
        return DB::transaction(function () use ($profile, $username, $students): string {
            $guardian = Guardian::query()->create($profile);
            $this->attachStudents($guardian, $students);

            return $this->issueSetupLink($guardian, $username);
        }, attempts: 3);
    }

    /** @param  array<array{student_id: int|string, relationship: string}>  $students */
    public function linkStudents(Guardian $guardian, array $students): void
    {
        DB::transaction(function () use ($guardian, $students): void {
            $account = Guardian::query()->lockForUpdate()->findOrFail($guardian->id);
            $this->attachStudents($account, $students);
        }, attempts: 3);
    }

    /** @param  array<array{student_id: int|string, relationship: string}>  $students */
    private function attachStudents(Guardian $guardian, array $students): void
    {
        $links = collect($students)->mapWithKeys(fn (array $student): array => [
            (int) $student['student_id'] => ['relationship' => $student['relationship']],
        ]);

        if ($links->isEmpty() || $links->count() !== count($students)) {
            throw ValidationException::withMessages(['students' => 'Choose at least one student and list each student once.']);
        }

        $studentIds = $links->keys()->all();
        $active = Student::query()->active()->whereKey($studentIds)->orderBy('id')->lockForUpdate()->pluck('id');
        if ($active->count() !== $links->count()) {
            throw ValidationException::withMessages(['students' => 'Each selected student must have an active record.']);
        }

        if ($guardian->students()->whereKey($studentIds)->exists()) {
            throw ValidationException::withMessages(['students' => 'One or more students are already linked to this guardian.']);
        }

        $guardian->students()->attach($links->all());
    }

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
