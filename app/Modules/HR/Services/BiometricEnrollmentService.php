<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\Employee;
use App\Modules\Students\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class BiometricEnrollmentService
{
    public function __construct(private FutronicScanner $scanner) {}

    public function enrollmentFor(Employee|Student $person): ?BiometricEnrollment
    {
        return BiometricEnrollment::query()->where($this->ownerKey($person), $person->getKey())->first();
    }

    public function assignCard(Employee|Student $person, #[SensitiveParameter] string $cardCode): void
    {
        $card = self::normalizeCard($cardCode);

        try {
            $this->saveCredential($person, [
                'card_hash' => $this->cardHash($card),
                'card_suffix' => substr($card, -4),
                'card_number' => $card,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['card_code' => 'This card is already assigned. Use another card or remove its previous assignment first.']);
        }
    }

    public function enrollFingerprint(Employee|Student $person): void
    {
        $this->saveCredential($person, ['fingerprint' => $this->scanner->capture()]);
    }

    public function removeCard(Employee|Student $person): void
    {
        $this->clearCredential($person, ['card_hash' => null, 'card_suffix' => null, 'card_number' => null, 'fingerprint_bypass' => false]);
    }

    public function removeFingerprint(Employee|Student $person): void
    {
        $this->clearCredential($person, ['fingerprint' => null]);
    }

    public function setFingerprintBypass(Employee|Student $person, bool $enabled): void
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
    private function saveCredential(Employee|Student $person, #[SensitiveParameter] array $attributes, bool $requiresActiveCard = false): void
    {
        DB::transaction(function () use ($person, $attributes, $requiresActiveCard): void {
            $owner = $person->newQuery()->active()->lockForUpdate()->find($person->getKey());
            if ($owner === null) {
                throw ValidationException::withMessages(['person_id' => 'Select an active employee or student assistant.']);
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
    private function clearCredential(Employee|Student $person, array $attributes): void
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

    private function ownerKey(Employee|Student $person): string
    {
        return $person instanceof Employee ? 'employee_id' : 'student_id';
    }
}
