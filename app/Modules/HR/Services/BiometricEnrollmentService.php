<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\Students\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class BiometricEnrollmentService
{
    public function __construct(private FutronicScanner $scanner) {}

    public function enrollmentFor(Employee|SecurityMaintenancePerson|Student $person): ?BiometricEnrollment
    {
        return BiometricEnrollment::query()->where($this->ownerKey($person), $person->getKey())->first();
    }

    public function assignCard(Employee|SecurityMaintenancePerson|Student $person, #[SensitiveParameter] string $cardCode): void
    {
        $attributes = $this->cardAttributes($cardCode);

        try {
            $this->saveCredential($person, $attributes);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['card_code' => 'This card is already assigned. Use another card or remove its previous assignment first.']);
        }
    }

    /** @return 'assigned'|'unchanged'|'conflicts'|'inactive'|'missing_profile'|'invalid_card' */
    public function importSecurityMaintenanceCard(string $legacyId, #[SensitiveParameter] string $cardCode, bool $dryRun): string
    {
        try {
            $attributes = $this->cardAttributes($cardCode);
        } catch (ValidationException) {
            return 'invalid_card';
        }

        try {
            return DB::transaction(function () use ($legacyId, $attributes, $dryRun): string {
                $person = SecurityMaintenancePerson::withTrashed()->where('legacy_guard_id', $legacyId)
                    ->lockForUpdate()->first();

                if ($person === null) {
                    return 'missing_profile';
                }
                if ($person->trashed() || ! $person->is_active) {
                    return 'inactive';
                }

                $enrollment = BiometricEnrollment::query()->where('security_maintenance_id', $person->id)->lockForUpdate()->first();
                if ($enrollment?->revoked_at !== null
                    || ($enrollment?->hasCard() && $enrollment->card_hash !== $attributes['card_hash'])) {
                    return 'conflicts';
                }
                if ($enrollment?->card_hash === $attributes['card_hash']
                    && $enrollment->getRawOriginal('card_number') !== null) {
                    return 'unchanged';
                }
                if (BiometricEnrollment::query()->where('card_hash', $attributes['card_hash'])
                    ->when($enrollment !== null, fn ($query) => $query->whereKeyNot($enrollment->getKey()))->exists()) {
                    return 'conflicts';
                }

                if (! $dryRun) {
                    ($enrollment ?? new BiometricEnrollment(['security_maintenance_id' => $person->id]))
                        ->fill($attributes)->save();
                }

                return 'assigned';
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            return 'conflicts';
        }
    }

    public function enrollFingerprint(Employee|SecurityMaintenancePerson|Student $person): void
    {
        $this->saveCredential($person, ['fingerprint' => $this->scanner->capture()]);
    }

    public function removeCard(Employee|SecurityMaintenancePerson|Student $person): void
    {
        $this->clearCredential($person, ['card_hash' => null, 'card_suffix' => null, 'card_number' => null, 'fingerprint_bypass' => false]);
    }

    public function removeFingerprint(Employee|SecurityMaintenancePerson|Student $person): void
    {
        $this->clearCredential($person, ['fingerprint' => null]);
    }

    public function setFingerprintBypass(Employee|SecurityMaintenancePerson|Student $person, bool $enabled): void
    {
        $this->saveCredential($person, ['fingerprint_bypass' => $enabled], requiresActiveCard: true);
    }

    public function findByCard(#[SensitiveParameter] string $cardCode): ?BiometricEnrollment
    {
        return BiometricEnrollment::query()
            ->where('card_hash', $this->cardHash(self::normalizeCard($cardCode)))
            ->whereNull('revoked_at')
            ->first();
    }

    /** @param array{card_hash?: string, card_suffix?: string, card_number?: string, fingerprint?: string, fingerprint_bypass?: bool} $attributes */
    private function saveCredential(Employee|SecurityMaintenancePerson|Student $person, #[SensitiveParameter] array $attributes, bool $requiresActiveCard = false): void
    {
        DB::transaction(function () use ($person, $attributes, $requiresActiveCard): void {
            $owner = $person->newQuery()->active()->lockForUpdate()->find($person->getKey());
            if ($owner === null) {
                throw ValidationException::withMessages(['person_id' => 'Select an active person.']);
            }

            $ownerKey = [$this->ownerKey($person) => $owner->getKey()];
            $enrollment = BiometricEnrollment::query()->where($ownerKey)->lockForUpdate()->first()
                ?? new BiometricEnrollment($ownerKey);

            if ($requiresActiveCard && (! $enrollment->hasCard() || $enrollment->revoked_at !== null)) {
                throw ValidationException::withMessages(['person_id' => 'Assign an RFID card to this person before enabling a fingerprint bypass.']);
            }

            $enrollment->fill([...$attributes, 'revoked_at' => null])->save();
        }, attempts: 3);
    }

    /** @param array{card_hash?: null, card_suffix?: null, card_number?: null, fingerprint?: null, fingerprint_bypass?: false} $attributes */
    private function clearCredential(Employee|SecurityMaintenancePerson|Student $person, array $attributes): void
    {
        DB::transaction(function () use ($person, $attributes): void {
            $enrollment = BiometricEnrollment::query()->where($this->ownerKey($person), $person->getKey())->lockForUpdate()->first();
            if ($enrollment === null) {
                return;
            }

            $enrollment->fill($attributes);
            if (! $enrollment->hasCard() && ! $enrollment->hasFingerprint()) {
                $enrollment->revoked_at ??= now();
            }

            $enrollment->save();
        }, attempts: 3);
    }

    /** @return array{card_hash: string, card_suffix: string, card_number: string} */
    private function cardAttributes(#[SensitiveParameter] string $cardCode): array
    {
        $card = self::normalizeCard($cardCode);

        return [
            'card_hash' => $this->cardHash($card),
            'card_suffix' => substr($card, -4),
            'card_number' => $card,
        ];
    }

    private static function normalizeCard(#[SensitiveParameter] string $cardCode): string
    {
        $card = strtoupper(trim($cardCode));
        if (! preg_match('/\A[A-Z0-9]{4,64}\z/', $card)) {
            throw ValidationException::withMessages(['card_code' => 'Scan an RFID card with a valid ID.']);
        }

        return $card;
    }

    private function cardHash(#[SensitiveParameter] string $cardCode): string
    {
        return hash_hmac('sha256', 'pwc-rfid:'.$cardCode, config('app.key'));
    }

    private function ownerKey(Employee|SecurityMaintenancePerson|Student $person): string
    {
        return match (true) {
            $person instanceof Employee => 'employee_id',
            $person instanceof SecurityMaintenancePerson => 'security_maintenance_id',
            default => 'student_id',
        };
    }
}
