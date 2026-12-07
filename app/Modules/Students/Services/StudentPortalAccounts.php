<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Events\AuditCustom;
use SensitiveParameter;

class StudentPortalAccounts
{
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

        return $student->portal_requires_setup || ($student->getAuthPassword() !== null
            && Hash::check($student->student_no, $student->getAuthPassword()));
    }

    public function resetPassword(Student $student): void
    {
        $student->forceFill([
            'portal_password' => null,
            'portal_requires_setup' => true,
            'portal_setup_requires_approval' => true,
            'portal_setup_code_hash' => hash('sha256', self::newSetupToken()),
            'portal_failed_attempts' => 0,
        ])->saveQuietly();

        $this->auditReset($student, 'portal_password_reset', ['portal_password' => 'reset']);
    }

    public function requestResetSetup(Student $student): string
    {
        $reference = Str::upper(Str::random(10));
        Cache::put($this->resetSetupKey($student, $reference), false, now()->addMinutes(15));

        return $reference;
    }

    public function resetSetupApproval(Student $student, ?string $reference): ?bool
    {
        return $student->portal_setup_requires_approval && $student->portal_setup_code_hash !== null && $reference !== null
            ? Cache::get($this->resetSetupKey($student, $reference))
            : null;
    }

    public function approveResetSetup(Student $student, string $reference): bool
    {
        $reference = Str::upper(trim($reference));
        $approval = $this->resetSetupApproval($student, $reference);
        if ($approval === null) {
            return false;
        }
        if ($approval) {
            return true;
        }

        Cache::put($this->resetSetupKey($student, $reference), true, now()->addMinutes(15));
        $this->auditReset($student, 'portal_setup_approved', ['portal_setup' => 'approved']);

        return true;
    }

    private function resetSetupKey(Student $student, string $reference): string
    {
        return "student-portal-reset:{$student->id}:{$student->portal_setup_code_hash}:{$reference}";
    }

    /** @param array<string, string> $changes */
    private function auditReset(Student $student, string $event, array $changes): void
    {
        $student->auditEvent = $event;
        $student->isCustomEvent = true;
        $student->auditCustomOld = [];
        $student->auditCustomNew = $changes;
        event(new AuditCustom($student));
        $student->isCustomEvent = false;
        $student->auditEvent = null;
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
                $account = Student::query()->active()->where('portal_requires_setup', true)->lockForUpdate()->find($student->id);
                if ($account === null || $account->portal_setup_code_hash === null
                    || ! hash_equals($account->portal_setup_code_hash, $setupHash)) {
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
                if (Student::withTrashed()->whereKeyNot($account->id)->whereRaw('LOWER(student_no) = ?', [$loginId])->exists()) {
                    throw ValidationException::withMessages(['username' => 'This username is already in use.']);
                }

                $account->forceFill([
                    'portal_username' => $loginId,
                    'portal_username_display' => $username,
                    'portal_password' => Hash::make($password),
                    'portal_requires_setup' => false,
                    'portal_setup_requires_approval' => false,
                    'portal_setup_code_hash' => null,
                    'portal_failed_attempts' => 0,
                ])->save();

                return $account;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'This username is already in use.']);
        }
    }
}
