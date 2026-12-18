<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\Employee;
use Carbon\CarbonImmutable;

class SecurityMaintenanceDtrService
{
    public const MAX_SHIFT_HOURS = 24;

    public function cards(SecurityMaintenanceType $designation, ?int $employeeId, CarbonImmutable $from, CarbonImmutable $through): iterable
    {
        $employees = Employee::withTrashed()->where('security_maintenance_type', $designation->value)
            ->when($employeeId !== null, fn ($query) => $query->whereKey($employeeId))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');

        foreach ($employees->lazy() as $employee) {
            $enrollment = BiometricEnrollment::query()->where('employee_id', $employee->id)->first(['id']);
            $punches = $enrollment?->punches()
                ->whereBetween('punched_at', [$from->subHours(self::MAX_SHIFT_HOURS), $through->addHours(self::MAX_SHIFT_HOURS)])
                ->orderBy('punched_at')->orderBy('id')->get() ?? collect();

            $sessions = [];
            $totalMinutes = 0;
            $start = null;
            foreach ($punches as $punch) {
                if ($punch->direction === 'in') {
                    if ($start !== null && $start->punched_at->betweenIncluded($from, $through)) {
                        $sessions[] = $this->session($start, null);
                    }
                    $start = $punch;

                    continue;
                }

                if ($start !== null && $start->punched_at->diffInMinutes($punch->punched_at) <= self::MAX_SHIFT_HOURS * 60) {
                    if ($start->punched_at->betweenIncluded($from, $through)) {
                        $session = $this->session($start, $punch);
                        $sessions[] = $session;
                        $totalMinutes += $session['minutes'];
                    }
                } else {
                    if ($start !== null && $start->punched_at->betweenIncluded($from, $through)) {
                        $sessions[] = $this->session($start, null);
                    }
                    if ($punch->punched_at->betweenIncluded($from, $through)) {
                        $sessions[] = $this->session(null, $punch);
                    }
                }
                $start = null;
            }
            if ($start !== null && $start->punched_at->betweenIncluded($from, $through)) {
                $sessions[] = $this->session($start, null);
            }

            yield ['employee' => $employee, 'sessions' => $sessions, 'totalMinutes' => $totalMinutes];
        }
    }

    /** @return array{in: ?string, out: ?string, minutes: ?int} */
    private function session(?BiometricPunch $in, ?BiometricPunch $out): array
    {
        return [
            'in' => $in?->punched_at->format('M j, Y g:i A'),
            'out' => $out?->punched_at->format('M j, Y g:i A'),
            'minutes' => $in && $out ? (int) $in->punched_at->diffInMinutes($out->punched_at) : null,
        ];
    }
}
