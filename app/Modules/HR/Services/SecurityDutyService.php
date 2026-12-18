<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\SecurityDutySchedule;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Models\SecurityOvertimeApproval;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SecurityDutyService
{
    private const REGULAR_MINUTES = 480;

    public function __construct(private SecurityMaintenanceDtrService $dtr) {}

    public function assignSchedule(SecurityMaintenancePerson $person, array $data): SecurityDutySchedule
    {
        return DB::transaction(function () use ($person, $data): SecurityDutySchedule {
            $this->lock($person);
            $from = CarbonImmutable::parse($data['effective_from']);
            $schedule = SecurityDutySchedule::query()->where('personnel_id', $person->id);
            $sameDate = (clone $schedule)->whereDate('effective_from', $from)->exists();
            if ($sameDate) {
                throw ValidationException::withMessages(['effective_from' => 'A schedule already starts on this date.']);
            }
            $next = (clone $schedule)->whereDate('effective_from', '>', $from)->orderBy('effective_from')->first();
            $prior = (clone $schedule)->whereDate('effective_from', '<', $from)->latest('effective_from')->first();
            if ($prior && ($prior->effective_through === null || $prior->effective_through->gte($from))) {
                $prior->update(['effective_through' => $from->subDay()->toDateString()]);
            }

            return SecurityDutySchedule::query()->create([
                ...$data, 'personnel_id' => $person->id,
                'effective_through' => $next?->effective_from->copy()->subDay()->toDateString(),
            ]);
        }, attempts: 3);
    }

    public function cutoff(SecurityMaintenancePerson $person, CarbonImmutable $from, CarbonImmutable $through): array
    {
        $schedules = SecurityDutySchedule::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('personnel_id')->orWhere('personnel_id', $person->id))
            ->when($person->designation !== SecurityMaintenanceType::Guard,
                fn ($query) => $query->whereNotNull('personnel_id'))->get();
        $approvals = SecurityOvertimeApproval::query()->where('personnel_id', $person->id)->where('status', 'approved')
            ->whereBetween('time_in', [$from, $through])->get()->keyBy(fn (SecurityOvertimeApproval $approval): string => $approval->time_in_key.'|'.$approval->time_out_key);
        $rows = [];
        foreach ($this->dtr->sessions($person, $from, $through) as $session) {
            $rows[] = $this->compute($session, $schedules, $approvals);
        }

        return $rows;
    }

    public function approve(SecurityMaintenancePerson $person, CarbonImmutable $day, string $pair, User $actor, ?string $remarks): void
    {
        abort_unless($person->designation === SecurityMaintenanceType::Guard, 404);
        DB::transaction(function () use ($person, $day, $pair, $actor, $remarks): void {
            $this->lock($person);
            $row = collect($this->cutoff($person, $day->startOfDay(), $day->endOfDay()))->firstWhere('pair', $pair);
            if (! $row || $row['computed_ot'] < 60 || $row['hourly_rate'] === null || BigDecimal::of($row['hourly_rate'])->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(['pair' => 'Select a complete guard shift with overtime and an hourly rate.']);
            }

            [$in, $out] = explode('|', $pair, 2);
            $approval = SecurityOvertimeApproval::query()->firstOrNew(['time_in_key' => $in, 'time_out_key' => $out]);
            if ($approval->status === 'approved') {
                throw ValidationException::withMessages(['pair' => 'Overtime for this shift is already approved. Revert it before making a change.']);
            }
            $approval->fill([
                'personnel_id' => $person->id,
                'time_in' => $row['in_punch']['time']->toDateTimeString(), 'time_out' => $row['out_punch']['time']->toDateTimeString(),
                'regular_minutes' => min(self::REGULAR_MINUTES, $row['minutes']),
                'overtime_minutes' => max(0, $row['minutes'] - self::REGULAR_MINUTES),
                'hourly_rate' => $row['hourly_rate'], 'amount' => $this->pay($row['computed_ot'], $row['hourly_rate']),
                'status' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now(), 'remarks' => $remarks,
            ])->save();
        }, attempts: 3);
    }

    public function revert(SecurityOvertimeApproval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $this->lock($approval->person);
            SecurityOvertimeApproval::query()->whereKey($approval->id)->lockForUpdate()->firstOrFail()
                ->update(['status' => 'rejected']);
        }, attempts: 3);
    }

    public function totals(array $rows): array
    {
        $totals = ['days' => 0, 'regular_days' => 0, 'graveyard_days' => 0, 'regular_minutes' => 0, 'graveyard_minutes' => 0,
            'worked' => 0, 'late' => 0, 'undertime' => 0, 'approved_ot' => 0, 'regular_pay' => BigDecimal::zero(), 'graveyard_pay' => BigDecimal::zero(),
            'approved_pay' => BigDecimal::zero(), 'deduction' => BigDecimal::zero(), 'total_pay' => BigDecimal::zero()];
        $days = [];
        foreach ($rows as $row) {
            if ($row['minutes'] === null) {
                continue;
            }
            $date = $row['in_punch']['time']->toDateString();
            $days['days'][$date] = true;
            foreach (['late', 'undertime', 'approved_ot'] as $field) {
                $totals[$field] += $row[$field] ?? 0;
            }
            $totals['worked'] += $row['minutes'];
            $type = $row['graveyard'] ? 'graveyard' : 'regular';
            if ($row['schedule'] !== null) {
                $days[$type.'_days'][$date] = true;
                $totals[$type.'_minutes'] += $row['regular'];
                $totals[$type.'_pay'] = $totals[$type.'_pay']->plus($row['regular_pay'] ?? '0');
            }
            $totals['approved_pay'] = $totals['approved_pay']->plus($row['approved_pay']);
            $totals['deduction'] = $totals['deduction']->plus($row['deduction'] ?? '0');
        }
        foreach ($days as $field => $dates) {
            $totals[$field] = count($dates);
        }
        $totals['total_pay'] = $totals['regular_pay']->plus($totals['graveyard_pay'])->plus($totals['approved_pay']);

        return $totals;
    }

    public function combineTotals(Collection $totals): array
    {
        return $totals->reduce(function (array $result, array $row): array {
            foreach ($row as $key => $value) {
                $result[$key] = $value instanceof BigDecimal ? $value->plus($result[$key] ?? 0) : $value + ($result[$key] ?? 0);
            }

            return $result;
        }, []);
    }

    private function compute(array $session, Collection $schedules, Collection $approvals): array
    {
        $start = $session['in_punch']['time'] ?? null;
        $end = $session['out_punch']['time'] ?? null;
        $pair = $start && $end ? $session['in_punch']['key'].'|'.$session['out_punch']['key'] : null;
        $approval = $pair === null ? null : $approvals->get($pair);
        if ($approval && (! $approval->time_in->equalTo($start) || ! $approval->time_out->equalTo($end))) {
            $approval = null;
        }
        $schedule = $start && $end ? $this->matchSchedule($schedules, $start, $end) : null;
        $row = [...$session, 'pair' => $pair, 'schedule' => null, 'graveyard' => false,
            'late' => null, 'undertime' => null, 'regular' => null, 'computed_ot' => 0,
            'monthly_rate' => null, 'daily_rate' => null, 'hourly_rate' => null, 'deduction' => null, 'regular_pay' => null,
            'approved_ot' => $approval?->overtime_minutes ?? 0, 'approved_pay' => $approval?->amount ?? '0.00',
            'approved' => $approval !== null,
        ];
        if ($schedule === null) {
            return $row;
        }

        [$shift, $scheduledIn, $scheduledOut] = $schedule;
        $late = max(0, (int) $scheduledIn->diffInMinutes($start));
        $undertime = max(0, (int) $end->diffInMinutes($scheduledOut));
        $regular = max(0, self::REGULAR_MINUTES - $late - $undertime);

        return array_replace($row, [
            'schedule' => $shift->name, 'graveyard' => $shift->graveyard, 'late' => $late, 'undertime' => $undertime,
            'regular' => $regular, 'computed_ot' => intdiv(max(0, (int) $scheduledOut->diffInMinutes($end)), 60) * 60,
            'monthly_rate' => $shift->monthly_rate, 'daily_rate' => $shift->daily_rate, 'hourly_rate' => $shift->hourly_rate,
            'deduction' => $this->pay($late + $undertime, $shift->hourly_rate),
            'regular_pay' => $this->pay($regular, $shift->hourly_rate),
        ]);
    }

    private function matchSchedule(Collection $schedules, CarbonImmutable $in, CarbonImmutable $out): ?array
    {
        $matches = [];
        foreach ($schedules as $shift) {
            foreach ([$in->startOfDay(), $in->subDay()->startOfDay()] as $day) {
                if (($shift->effective_from && $day->lt($shift->effective_from))
                    || ($shift->effective_through && $day->gt($shift->effective_through))) {
                    continue;
                }
                $start = CarbonImmutable::parse($day->toDateString().' '.$shift->starts_at);
                $end = CarbonImmutable::parse($day->toDateString().' '.$shift->ends_at);
                if ($end->lte($start)) {
                    $end = $end->addDay();
                }
                if ($in->betweenIncluded($start->subMinutes($shift->early_minutes), $end)) {
                    $matches[] = [[$shift->personnel_id === null, abs($out->diffInSeconds($end)), $shift->id], [$shift, $start, $end]];
                }
            }
        }
        usort($matches, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $matches[0][1] ?? null;
    }

    private function pay(int $minutes, ?string $rate): ?string
    {
        return $rate === null ? null : (string) BigDecimal::of($rate)->multipliedBy($minutes)->dividedBy(60, 2, RoundingMode::HalfUp);
    }

    private function lock(SecurityMaintenancePerson $person): void
    {
        SecurityMaintenancePerson::withTrashed()->whereKey($person->id)->lockForUpdate()->firstOrFail();
    }
}
