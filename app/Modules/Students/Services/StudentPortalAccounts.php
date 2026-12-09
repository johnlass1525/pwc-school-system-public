<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Events\AuditCustom;
use SensitiveParameter;

class StudentPortalAccounts
{
    private const TEMPORARY_PASSWORD_LIFETIME_MINUTES = 60;

    private const TEMPORARY_PASSWORD_MAX_ATTEMPTS = 5;

    public static function newSetupToken(): string
    {
        return Str::random(32);
    }

    public static function setupLink(Student $student, string $token): string
    {
        return rtrim(config('app.url'), '/').route('student-portal.setup-link', [
            'student' => $student,
            'token' => $token,
        ], absolute: false);
    }

    public function findForLogin(string $loginId): ?Student
    {
        $loginId = Str::lower($loginId);

        return Student::query()->active()->where(fn (Builder $accounts) => $accounts->where('portal_username', $loginId)
            ->orWhere(fn (Builder $default) => $default->whereNull('portal_username')->whereRaw('LOWER(student_no) = ?', [$loginId])))
            ->first();
    }

    public function recordFailure(?Student $student): void
    {
        if ($student !== null) {
            Student::query()->whereKey($student->id)->increment('portal_failed_attempts');
        }
    }

    public function clearFailures(Student $student): void
    {
        if ($student->portal_failed_attempts > 0) {
            Student::query()->whereKey($student->id)->update(['portal_failed_attempts' => 0]);
        }
    }

    public function hasDefaultCredentials(Student $student): bool
    {
        if (Str::lower($student->portalLoginId()) !== Str::lower($student->student_no)) {
            return false;
        }

        return $student->portal_requires_setup
            ? $student->portal_setup_code_hash !== null
            : $student->getAuthPassword() !== null && Hash::check($student->student_no, $student->getAuthPassword());
    }

    /** Return a private setup link when an older default account needs one. */
    public function setCredentialSetupAllowed(Student $student, bool $allowed): ?string
    {
        return DB::transaction(function () use ($student, $allowed): ?string {
            $account = Student::query()->active()->lockForUpdate()->find($student->id);
            if ($account === null || ! $this->hasDefaultCredentials($account)) {
                throw ValidationException::withMessages(['allowCredentialSetup' => 'This student no longer has an active default account.']);
            }

            $account->portal_setup_paused = ! $allowed;
            if ($allowed && ! $account->portal_requires_setup) {
                $token = self::newSetupToken();
                $account->forceFill([
                    'portal_password' => null,
                    'portal_requires_setup' => true,
                    'portal_setup_code_hash' => hash('sha256', $token),
                ])->save();

                return self::setupLink($account, $token);
            }

            $account->save();

            return null;
        });
    }

    public function resetPassword(Student $student): string
    {
        return DB::transaction(function () use ($student): string {
            $account = Student::query()->lockForUpdate()->findOrFail($student->id);
            $previousPasswordHash = $account->getAuthPassword();
            do {
                $temporaryPassword = (string) random_int(100000, 999999);
            } while ($temporaryPassword === $account->student_no
                || ($previousPasswordHash !== null && password_verify($temporaryPassword, $previousPasswordHash)));

            $account->forceFill([
                'portal_password' => Hash::make($temporaryPassword),
                'portal_requires_setup' => true,
                'portal_setup_paused' => false,
                'portal_setup_code_hash' => null,
                'portal_temporary_password_expires_at' => now()->addMinutes(self::TEMPORARY_PASSWORD_LIFETIME_MINUTES),
                'portal_failed_attempts' => 0,
            ])->saveQuietly();

            $account->auditEvent = 'portal_password_reset';
            $account->isCustomEvent = true;
            $account->auditCustomOld = [];
            $account->auditCustomNew = ['portal_password' => 'reset'];
            event(new AuditCustom($account));

            return $temporaryPassword;
        });
    }

    public function attemptSetup(Student $student, #[SensitiveParameter] string $password): ?Student
    {
        return DB::transaction(function () use ($student, $password): ?Student {
            $account = Student::query()->active()->where('portal_requires_setup', true)
                ->where('portal_username', $student->portal_username)->lockForUpdate()->find($student->id);
            if ($account === null || $this->temporaryPasswordIsExpired($account) || $this->temporaryPasswordIsLocked($account)) {
                return null;
            }

            $hasSetupLink = $account->portal_setup_code_hash !== null;
            $passwordHash = $account->getAuthPassword();
            $matches = $hasSetupLink ? hash_equals($account->student_no, $password)
                : $passwordHash !== null && Hash::check($password, $passwordHash);
            if ($matches) {
                return $account;
            }

            if ($hasSetupLink || $passwordHash !== null) {
                $this->recordFailure($account);
            }

            return null;
        });
    }

    public function temporaryPasswordIsExpired(Student $student): bool
    {
        return $student->portal_temporary_password_expires_at?->lte(now()) ?? false;
    }

    public function temporaryPasswordIsLocked(Student $student): bool
    {
        return $student->portal_temporary_password_expires_at !== null
            && $student->portal_failed_attempts >= self::TEMPORARY_PASSWORD_MAX_ATTEMPTS;
    }

    public function setupProof(Student $student): ?string
    {
        if ($this->temporaryPasswordIsExpired($student)) {
            return null;
        }

        $passwordHash = $student->getAuthPassword();

        return $student->portal_setup_code_hash ?? ($passwordHash === null ? null : hash('sha256', $passwordHash));
    }

    public function resetLoginId(Student $student): void
    {
        $student->forceFill(['portal_username' => null, 'portal_username_display' => null])->save();
    }

    public function resetRetries(Student $student): void
    {
        $student->forceFill(['portal_failed_attempts' => 0])->save();
    }

    public function finishSetup(Student $student, string $setupHash, string $username, #[SensitiveParameter] string $password): ?Student
    {
        $loginId = Str::lower($username);

        try {
            return DB::transaction(function () use ($student, $setupHash, $username, $loginId, $password): ?Student {
                $account = Student::query()->active()->where('portal_requires_setup', true)
                    ->where('portal_setup_paused', false)->lockForUpdate()->find($student->id);
                $currentProof = $account ? $this->setupProof($account) : null;
                if ($currentProof === null || ! hash_equals($currentProof, $setupHash)) {
                    return null;
                }

                if ($account->student_no === $password) {
                    throw ValidationException::withMessages(['password' => 'Choose a password different from your student ID.']);
                }
                if (str_contains($password, "\0")) {
                    throw ValidationException::withMessages(['password' => 'Enter a password you can type in the sign-in form.']);
                }
                if (Hash::getDefaultDriver() === 'bcrypt' && strlen($password) > min(72, config('hashing.bcrypt.limit') ?: 72)) {
                    throw ValidationException::withMessages(['password' => 'That password is too long. Try a shorter password.']);
                }
                if ($account->getAuthPassword() !== null && Hash::check($password, $account->getAuthPassword())) {
                    throw ValidationException::withMessages(['password' => 'Choose a password different from your temporary password.']);
                }
                if (Student::withTrashed()->whereKeyNot($account->id)->whereRaw('LOWER(student_no) = ?', [$loginId])->exists()) {
                    throw ValidationException::withMessages(['username' => 'This username is already in use.']);
                }

                $account->forceFill([
                    'portal_username' => $loginId,
                    'portal_username_display' => $username,
                    'portal_password' => Hash::make($password),
                    'portal_requires_setup' => false,
                    'portal_setup_code_hash' => null,
                    'portal_temporary_password_expires_at' => null,
                    'portal_failed_attempts' => 0,
                ])->save();

                return $account;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'This username is already in use.']);
        }
    }
}
