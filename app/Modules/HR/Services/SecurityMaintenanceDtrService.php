<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SecurityMaintenanceDtrService
{
    public const MAX_SHIFT_HOURS = 24;

    public function cards(SecurityMaintenanceType $designation, ?int $personnelId, CarbonImmutable $from, CarbonImmutable $through): iterable
    {
        $people = SecurityMaintenancePerson::withTrashed()->where('designation', $designation->value)
            ->when($personnelId !== null, fn ($query) => $query->whereKey($personnelId))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');

        foreach ($people->lazy() as $person) {
            $window = [$from->subHours(self::MAX_SHIFT_HOURS), $through->addHours(self::MAX_SHIFT_HOURS)];
            $live = BiometricPunch::query()->select('punched_at', 'direction')
                ->whereHas('enrollment', fn ($query) => $query->where('security_maintenance_id', $person->id))
                ->whereBetween('punched_at', $window)->toBase();
            $punches = DB::table(SecurityMaintenanceImportService::PUNCH_TABLE)->select('punched_at', 'direction')
                ->where('security_maintenance_id', $person->id)->whereBetween('punched_at', $window)
                ->union($live)->orderBy('punched_at')->orderBy('direction')->get();

            $sessions = [];
            $totalMinutes = 0;
            $start = null;
            foreach ($punches as $punch) {
                $time = CarbonImmutable::parse($punch->punched_at);
                if ($punch->direction === 'unk') {
                    if ($time->betweenIncluded($from, $through)) {
                        $sessions[] = [
                            'in' => null, 'out' => null, 'minutes' => null,
                            'unclassified' => $time->format('M j, Y g:i A'),
                        ];
                    }

                    continue;
                }

                if ($punch->direction === 'in') {
                    if ($start !== null && $start->betweenIncluded($from, $through)) {
                        $sessions[] = $this->session($start, null);
                    }
                    $start = $time;

                    continue;
                }

                if ($start !== null && $start->diffInMinutes($time) <= self::MAX_SHIFT_HOURS * 60) {
                    if ($start->betweenIncluded($from, $through)) {
                        $session = $this->session($start, $time);
                        $sessions[] = $session;
                        $totalMinutes += $session['minutes'];
                    }
                } else {
                    if ($start !== null && $start->betweenIncluded($from, $through)) {
                        $sessions[] = $this->session($start, null);
                    }
                    if ($time->betweenIncluded($from, $through)) {
                        $sessions[] = $this->session(null, $time);
                    }
                }
                $start = null;
            }
            if ($start !== null && $start->betweenIncluded($from, $through)) {
                $sessions[] = $this->session($start, null);
            }

            yield ['person' => $person, 'sessions' => $sessions, 'totalMinutes' => $totalMinutes];
        }
    }

    /** @return array{in: ?string, out: ?string, minutes: ?int} */
    private function session(?CarbonImmutable $in, ?CarbonImmutable $out): array
    {
        return [
            'in' => $in?->format('M j, Y g:i A'),
            'out' => $out?->format('M j, Y g:i A'),
            'minutes' => $in && $out ? (int) $in->diffInMinutes($out) : null,
        ];
    }
}
