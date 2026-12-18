<?php

namespace App\Modules\HR\Services;

use App\Modules\Accounts\Enums\ParameterScreen;
use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\EdtrZone;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class BiometricAttendanceService
{
    private const REPEAT_INTERVAL_SECONDS = 5;

    private const RECENT_TAP_LIMIT = 3;

    public function __construct(
        private BiometricEnrollmentService $enrollments,
        private FutronicScanner $scanner,
        private AttendanceService $attendance,
    ) {}

    /** @return list<array{name: string, time: string, direction: string}> */
    public function recentTaps(): array
    {
        return BiometricPunch::query()
            ->whereDate('work_date', today()->toDateString())
            ->with([
                'enrollment:id,employee_id,student_id,security_maintenance_id',
                'enrollment.securityMaintenance:id,first_name,last_name,middle_name,suffix',
                'enrollment.employee:id,first_name,last_name,middle_name,suffix',
                'enrollment.student:id,first_name,last_name,middle_name,suffix',
            ])
            ->latest('punched_at')
            ->latest('id')
            ->limit(self::RECENT_TAP_LIMIT)
            ->get()
            ->map(fn (BiometricPunch $punch): array => [
                'name' => $punch->enrollment->person()?->full_name ?? '—',
                'time' => $punch->punched_at->format('g:i:s A'),
                'direction' => $punch->directionLabel(),
            ])
            ->all();
    }

    /** @return array{name: string, number: string, type: string, photo_path: ?string, initials: string, direction: string, time: string} */
    public function punch(#[SensitiveParameter] string $cardCode): array
    {
        $enrollment = $this->enrollments->findByCard($cardCode);
        $person = $enrollment?->person();

        if (! $person || ! $person->newQuery()->active()->whereKey($person->getKey())->exists()) {
            throw ValidationException::withMessages(['card_code' => 'No active RFID card assignment was found.']);
        }

        $settings = app(SystemParameters::class)->formData(ParameterScreen::Security);
        $group = match (true) {
            $person instanceof SecurityMaintenancePerson => 'security_maintenance_enabled',
            $person instanceof Student => 'assistants_enabled',
            default => 'employees_enabled',
        };
        if (! $settings[$group]) {
            throw ValidationException::withMessages(['card_code' => 'Kiosk attendance is currently disabled for this group.']);
        }

        if (! $enrollment->fingerprint_bypass) {
            if (! $enrollment->hasFingerprint()) {
                throw ValidationException::withMessages(['card_code' => 'This card is assigned. Ask HR to enroll your fingerprint before recording attendance.']);
            }

            if (! $this->scanner->matches($enrollment->fingerprint, $this->scanner->capture())) {
                throw ValidationException::withMessages(['card_code' => 'The fingerprint did not match. Scan the enrolled finger and try again.']);
            }
        }

        $punch = $this->recordPunch($enrollment, $person);

        return [
            'name' => $person->full_name,
            'number' => match (true) {
                $person instanceof Employee => $person->employee_no,
                $person instanceof SecurityMaintenancePerson => $person->personnel_no,
                default => $person->student_no,
            },
            'type' => match (true) {
                $person instanceof Employee => 'Employee',
                $person instanceof SecurityMaintenancePerson => $person->designation->getLabel(),
                default => 'Student assistant',
            },
            'photo_path' => $person->photo_path,
            'initials' => mb_strtoupper(mb_substr($person->first_name, 0, 1).mb_substr($person->last_name, 0, 1)),
            'direction' => $punch->directionLabel(),
            'time' => $punch->punched_at->format('g:i A'),
        ];
    }

    private function recordPunch(BiometricEnrollment $enrollment, Employee|SecurityMaintenancePerson|Student $person): BiometricPunch
    {
        return DB::transaction(function () use ($enrollment, $person): BiometricPunch {
            $owner = $person->newQuery()->active()->lockForUpdate()->find($person->getKey());
            $current = BiometricEnrollment::query()->lockForUpdate()->find($enrollment->getKey());

            if (! $owner || ! $current?->canRecordAttendance() || $current->card_hash !== $enrollment->card_hash
                || $current->fingerprint_bypass !== $enrollment->fingerprint_bypass
                || (! $enrollment->fingerprint_bypass && $current->getRawOriginal('fingerprint') !== $enrollment->getRawOriginal('fingerprint'))) {
                throw ValidationException::withMessages(['card_code' => 'Enrollment changed during the scan. Tap the card again.']);
            }

            $now = now();
            $date = $now->toDateString();
            $punches = $current->punches();
            if ($owner instanceof SecurityMaintenancePerson) {
                $punches->where('punched_at', '>=', $now->copy()->subHours(SecurityMaintenanceDtrService::MAX_SHIFT_HOURS));
            } else {
                $punches->whereDate('work_date', $date);
            }
            $lastPunch = $punches->latest('punched_at')->latest('id')->first();

            if ($lastPunch !== null && $lastPunch->punched_at->diffInSeconds($now) < self::REPEAT_INTERVAL_SECONDS) {
                throw ValidationException::withMessages(['card_code' => 'A punch was just recorded for this card.']);
            }

            $zoneId = EdtrZone::localKioskZoneId();
            $employeeZoneId = $owner instanceof Employee ? $owner->edtr_zone_id : null;
            $punch = $current->punches()->create([
                'work_date' => $date,
                'punched_at' => $now,
                'direction' => $lastPunch?->direction === 'in' ? 'out' : 'in',
                'fingerprint_bypassed' => $current->fingerprint_bypass,
                'edtr_zone_id' => $zoneId,
                'zone_assignment_matched' => $zoneId !== null && $employeeZoneId !== null ? $zoneId === (int) $employeeZoneId : null,
            ]);

            if ($owner instanceof Employee) {
                $this->updateEmployeeAttendance($owner, $punch);
            }

            return $punch;
        }, attempts: 3);
    }

    private function updateEmployeeAttendance(Employee $employee, BiometricPunch $punch): void
    {
        $date = $punch->work_date->toDateString();
        $log = AttendanceLog::query()->where('employee_id', $employee->id)
            ->whereDate('work_date', $date)->lockForUpdate()->first();

        if ($log?->source === 'manual') {
            return;
        }

        $time = $punch->punched_at->format('H:i:s');
        $timeIn = $log?->time_in;
        $timeOut = $log?->time_out;
        if ($punch->direction === 'in') {
            $timeIn = $timeIn === null ? $time : min($timeIn, $time);
        } else {
            $timeOut = $timeOut === null ? $time : max($timeOut, $time);
        }

        $this->attendance->record($employee, $date, $timeIn, $timeOut, 'biometric');
    }
}
