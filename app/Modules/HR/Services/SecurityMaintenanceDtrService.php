<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use Carbon\CarbonImmutable;

class SecurityMaintenanceDtrService
{
    public const MAX_SHIFT_HOURS = 24;

    public function __construct(private SecurityMaintenancePunchService $punches) {}

    public function cards(SecurityMaintenanceType $designation, ?int $personnelId, CarbonImmutable $from, CarbonImmutable $through): iterable
    {
        $people = SecurityMaintenancePerson::withTrashed()->where('designation', $designation->value)
            ->when($personnelId !== null, fn ($query) => $query->whereKey($personnelId))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');

        foreach ($people->lazy() as $person) {
            $sessions = $this->sessions($person, $from, $through);

            yield ['person' => $person, 'sessions' => $sessions, 'totalMinutes' => array_sum(array_column($sessions, 'minutes'))];
        }
    }

    public function sessions(SecurityMaintenancePerson $person, CarbonImmutable $from, CarbonImmutable $through): array
    {
        $punches = $this->punches->effectivePunches($person, $from->subHours(self::MAX_SHIFT_HOURS), $through->addHours(self::MAX_SHIFT_HOURS))
            ->unique(fn (array $punch): string => $punch['time']->toDateTimeString().'|'.$punch['direction']);

        $sessions = [];
        $start = null;
        foreach ($punches as $punch) {
            $time = $punch['time'];
            if ($punch['direction'] === 'unk') {
                if ($time->betweenIncluded($from, $through)) {
                    $sessions[] = [
                        'in' => null, 'out' => null, 'minutes' => null,
                        'unclassified' => $time->format('M j, Y g:i A'),
                    ];
                }

                continue;
            }

            if ($punch['direction'] === 'in') {
                if ($start !== null && $start['time']->betweenIncluded($from, $through)) {
                    $sessions[] = $this->session($start, null);
                }
                $start = $punch;

                continue;
            }

            if ($start !== null && $start['time']->diffInMinutes($time) <= self::MAX_SHIFT_HOURS * 60) {
                if ($start['time']->betweenIncluded($from, $through)) {
                    $sessions[] = $this->session($start, $punch);
                }
            } else {
                if ($start !== null && $start['time']->betweenIncluded($from, $through)) {
                    $sessions[] = $this->session($start, null);
                }
                if ($time->betweenIncluded($from, $through)) {
                    $sessions[] = $this->session(null, $punch);
                }
            }
            $start = null;
        }
        if ($start !== null && $start['time']->betweenIncluded($from, $through)) {
            $sessions[] = $this->session($start, null);
        }

        return $sessions;
    }

    private function session(?array $in, ?array $out): array
    {
        return [
            'in' => isset($in['time']) ? $in['time']->format('M j, Y g:i A') : null,
            'out' => isset($out['time']) ? $out['time']->format('M j, Y g:i A') : null,
            'minutes' => $in && $out ? (int) $in['time']->diffInMinutes($out['time']) : null,
            'in_punch' => $in,
            'out_punch' => $out,
        ];
    }
}
