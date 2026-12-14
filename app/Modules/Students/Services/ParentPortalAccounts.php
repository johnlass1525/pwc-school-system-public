<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class ParentPortalAccounts
{
    private const MAX_TEMPORARY_ATTEMPTS = 5;

    public const MIN_TEMPORARY_PASSWORD_LENGTH = 6;

    public const MIN_PERSONAL_PASSWORD_LENGTH = 10;

    public static function normalizeUsername(string $username): string
    {
        return Str::lower(trim($username));
    }

    public static function passwordCharacters(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                $fail('Use a password with up to 72 bytes and no null characters.');
            }
        };
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<array{student_id: int|string, relationship: string}>  $students
     */
    public function registerGuardian(#[SensitiveParameter] array $profile, string $username, #[SensitiveParameter] string $password, array $students): void
    {
        DB::transaction(function () use ($profile, $username, $password, $students): void {
            $guardian = Guardian::query()->create($profile);
            $this->attachStudents($guardian, $students);
            $this->issueTemporaryCredentials($guardian, $username, $password);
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

    public function issueTemporaryCredentials(Guardian $guardian, string $username, #[SensitiveParameter] string $password): void
    {
        $loginId = self::normalizeUsername($username);
        if ($loginId === $password) {
            throw ValidationException::withMessages(['password' => 'Choose a temporary password different from the username.']);
        }

        try {
            DB::transaction(function () use ($guardian, $loginId, $password): void {
                $account = Guardian::query()->lockForUpdate()->findOrFail($guardian->id);
                if (! $account->portalStudents()->exists()) {
                    throw ValidationException::withMessages(['username' => 'Link this guardian to an active student before setting up portal access.']);
                }
                if ($account->getAuthPassword() !== null && Hash::check($password, $account->getAuthPassword())) {
                    throw ValidationException::withMessages(['password' => 'Choose a different temporary password.']);
                }

                $account->forceFill([
                    'portal_username' => $loginId,
                    'portal_password' => Hash::make($password),
                    'portal_enabled' => false,
                    'portal_requires_setup' => true,
                    'portal_failed_attempts' => 0,
                    'portal_setup_token_hash' => null,
                    'portal_setup_expires_at' => null,
                ])->save();
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'This username is already in use.']);
        }
    }

    public function findForLogin(string $username): ?Guardian
    {
        return Guardian::query()->where('portal_username', self::normalizeUsername($username))->first();
    }

    public function attemptSetup(Guardian $guardian, #[SensitiveParameter] string $password): ?Guardian
    {
        return DB::transaction(function () use ($guardian, $password): ?Guardian {
            $account = Guardian::query()->where('portal_requires_setup', true)
                ->where('portal_username', $guardian->portal_username)->whereHas('portalStudents')
                ->lockForUpdate()->find($guardian->id);
            if ($account === null || $account->getAuthPassword() === null || $this->temporaryCredentialsLocked($account)) {
                return null;
            }

            if (! Hash::check($password, $account->getAuthPassword())) {
                $account->increment('portal_failed_attempts');

                return null;
            }

            return $account;
        }, attempts: 3);
    }

    public function temporaryCredentialsLocked(Guardian $guardian): bool
    {
        return $guardian->portal_requires_setup && $guardian->portal_failed_attempts >= self::MAX_TEMPORARY_ATTEMPTS;
    }

    public function setupProof(Guardian $guardian): ?string
    {
        $passwordHash = $guardian->getAuthPassword();

        return $guardian->portal_requires_setup && $passwordHash !== null ? hash('sha256', $passwordHash) : null;
    }

    public function revoke(Guardian $guardian): void
    {
        DB::transaction(function () use ($guardian): void {
            Guardian::query()->lockForUpdate()->findOrFail($guardian->id)->forceFill([
                'portal_password' => null,
                'portal_enabled' => false,
                'portal_requires_setup' => false,
                'portal_failed_attempts' => 0,
                'portal_setup_token_hash' => null,
                'portal_setup_expires_at' => null,
            ])->save();
        }, attempts: 3);
    }

    public function canCompleteSetup(Guardian $guardian, string $proof): bool
    {
        $currentProof = $this->setupProof($guardian);

        return $currentProof !== null && hash_equals($currentProof, $proof) && $guardian->portalStudents()->exists();
    }

    public function completeSetup(int $guardianId, string $proof, string $username, #[SensitiveParameter] string $password): ?Guardian
    {
        $loginId = self::normalizeUsername($username);

        try {
            return DB::transaction(function () use ($guardianId, $proof, $loginId, $password): ?Guardian {
                $account = Guardian::query()->lockForUpdate()->find($guardianId);
                if ($account === null || ! $this->canCompleteSetup($account, $proof)) {
                    return null;
                }
                if ($account->portal_username === $loginId) {
                    throw ValidationException::withMessages(['username' => 'Choose a username different from your temporary username.']);
                }
                if (Hash::check($password, $account->getAuthPassword())) {
                    throw ValidationException::withMessages(['password' => 'Choose a password different from your temporary password.']);
                }

                $account->forceFill([
                    'portal_username' => $loginId,
                    'portal_password' => Hash::make($password),
                    'portal_enabled' => true,
                    'portal_requires_setup' => false,
                    'portal_failed_attempts' => 0,
                ])->save();

                return $account;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'This username is already in use.']);
        }
    }
}
