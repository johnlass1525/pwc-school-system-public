<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DtrReportService
{
    public function __construct(private EdtrService $edtr, private AttendanceService $attendance) {}

    public function viewData(array $filters, ?string $printedBy): array
    {
        $from = Carbon::parse($filters['from']);
        $through = Carbon::parse($filters['through']);
        $query = $this->employees($filters, $from, $through);
        $pagination = ($filters['monthly'] || ($filters['all_on_one_page'] ?? false)) ? null : $query->paginate(25, pageName: 'dtrPage');
        $employees = $pagination?->getCollection() ?? $query->get();
        $settings = EdtrSetting::valuesFor('dtr-settings');
        $holidays = $this->holidaysForPeriod($from, $through);

        return [
            'from' => $from, 'through' => $through, 'filters' => $filters, 'pagination' => $pagination,
            'reports' => $this->build($employees, $from, $through, $filters, $holidays),
            'holidays' => $holidays,
            'clockFormat' => ($settings['time_format'] ?? '12') === '24' ? 'H:i' : 'g:i A',
            'showRemarks' => $settings['show_remarks'] ?? true,
            'graceMinutes' => (int) ($settings['grace_minutes'] ?? config('hr.schedule.grace_minutes')),
            'printedBy' => $printedBy,
        ];
    }

    public function employees(array $filters, Carbon $from, Carbon $through): Builder
    {
        $employeeId = $filters['employee_id'] ?? null;
        $employees = Employee::withTrashed(filled($employeeId))->with(['department' => fn ($query) => $query->withTrashed(), 'position' => fn ($query) => $query->withTrashed(), 'rehires'])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');

        if (filled($employeeId)) {
            $employees->whereKey($employeeId);
        } else {
            $employees->whereDate('date_hired', '<=', $through->toDateString())
                ->where(fn (Builder $query): Builder => $query->whereNull('date_separated')->orWhereDate('date_separated', '>=', $from->toDateString()));
        }

        if (filled($filters['employment_type'] ?? null)) {
            $type = EmployeeDropdownOptions::resolveLabels(['employment_type' => $filters['employment_type']]);
            $employees->where('employment_type', $type['employment_type'])
                ->when($type['dropdown_labels']['employment_type']['id'] ?? null,
                    fn (Builder $query, int $id): Builder => $query->where('dropdown_labels->employment_type->id', $id));
        }

        foreach (['college', 'department_id', 'team'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $employees->where($field, $filters[$field]);
            }
        }

        if (filled($filters['office_prefix'] ?? null)) {
            $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['office_prefix']));
            $employees->whereHas('department', fn (Builder $query): Builder => $query->withTrashed()
                ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$prefix.'%']));
        }

        foreach (['last_from' => '>=', 'last_through' => '<='] as $field => $comparison) {
            if (filled($filters[$field] ?? null)) {
                $employees->whereRaw("UPPER(SUBSTR(last_name, 1, 1)) {$comparison} ?", [$filters[$field]]);
            }
        }

        if (($filters['with_dtr'] ?? false) || ($filters['exceptions_only'] ?? false)) {
            $employees->whereHas('attendanceLogs', function (Builder $logs) use ($filters, $from, $through): void {
                $this->withinPeriod($logs, 'work_date', $from, $through);
                if ($filters['exceptions_only'] ?? false) {
                    $logs->where(fn (Builder $query): Builder => $query->where('minutes_late', '>', 0)->orWhere('minutes_undertime', '>', 0));
                }
            });
        }

        return $employees;
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @param  Collection<string, EdtrHoliday>|null  $holidays
     */
    public function build(Collection $employees, Carbon $from, Carbon $through, array $filters = [], ?Collection $holidays = null): Collection
    {
        if ($employees->isEmpty()) {
            return collect();
        }

        $dates = collect($from->daysUntil($through));
        $schedules = $this->edtr->schedulesForReport($employees, $dates);
        $employeeIds = $employees->pluck('id');
        $logs = $this->withinPeriod(AttendanceLog::query()->whereIn('employee_id', $employeeIds), 'work_date', $from, $through)
            ->get()->groupBy(['employee_id', fn (AttendanceLog $log): string => $log->work_date->toDateString()]);
        $punches = $this->withinPeriod(BiometricPunch::query()
            ->join('biometric_enrollments', 'biometric_enrollments.id', '=', 'biometric_punches.biometric_enrollment_id')
            ->whereIn('biometric_enrollments.employee_id', $employeeIds), 'biometric_punches.work_date', $from, $through)
            ->select('biometric_enrollments.employee_id', 'biometric_punches.work_date', 'biometric_punches.punched_at', 'biometric_punches.direction')
            ->orderBy('biometric_punches.punched_at')->orderBy('biometric_punches.id')
            ->get()->groupBy(['employee_id', fn (BiometricPunch $punch): string => $punch->work_date->toDateString()]);
        $holidays ??= $this->holidaysForPeriod($from, $through);

        return $employees->toBase()->map(function (Employee $employee) use ($dates, $schedules, $logs, $punches, $holidays, $filters): array {
            $rows = $dates->map(function (Carbon $date) use ($employee, $schedules, $logs, $punches, $holidays, $filters): array {
                $key = $date->toDateString();

                return $this->day(
                    $employee, $date, $schedules[$employee->id][$key], $logs->get($employee->id)?->get($key)?->first(),
                    $punches->get($employee->id)?->get($key, collect()) ?? collect(), $holidays->get($key),
                    $filters['exclude_grace'] ?? true, $filters['recompute'] ?? false,
                );
            });

            return [
                'employee' => $employee,
                'college_office' => collect([$employee->college, $employee->department?->name])->filter()->unique()->join(' / '),
                'rows' => ($filters['exceptions_only'] ?? false)
                    ? $rows->filter(fn (array $row): bool => $row['is_holiday'] || $row['late'] > 0 || $row['undertime'] > 0)
                    : $rows,
                'totals' => [
                    'required' => $rows->sum('required'),
                    'worked' => $rows->sum('worked'),
                    'late' => $rows->sum('late'),
                    'undertime' => $rows->sum('undertime'),
                    'awol' => $rows->sum('awol'),
                    'days_worked' => $rows->where('worked', '>', 0)->count(),
                ],
            ];
        });
    }

    /** @return Collection<string, EdtrHoliday> */
    private function holidaysForPeriod(Carbon $from, Carbon $through): Collection
    {
        return $this->withinPeriod(EdtrHoliday::query(), 'holiday_date', $from, $through)
            ->orderBy('holiday_date')->get()->keyBy(fn (EdtrHoliday $holiday): string => $holiday->holiday_date->toDateString());
    }

    private function withinPeriod(Builder $query, string $column, Carbon $from, Carbon $through): Builder
    {
        return $query->where($column, '>=', $from->toDateString())->where($column, '<', $through->copy()->addDay()->toDateString());
    }

    private function day(Employee $employee, Carbon $date, array $schedule, ?AttendanceLog $log, Collection $punches, ?EdtrHoliday $holiday, bool $excludeGrace, bool $recompute): array
    {
        $employed = $employee->employedOn($date);
        $scheduled = $employed && ! $schedule['non_dtr'] && ! $schedule['rest_day'] && $holiday === null;
        $required = $scheduled ? ($schedule['required_minutes'] ?? $this->workMinutes($schedule['time_in'], $schedule['time_out'], $schedule)) : 0;
        $pairs = $this->punchPairs($log, $punches);
        $worked = $pairs->sum(fn (array $pair): int => $this->workMinutes($pair['in'], $pair['out'], $schedule));
        $late = (int) ($log?->minutes_late ?? 0);
        if (! $excludeGrace && $log?->source === 'biometric' && $schedule['grace_minutes'] > 0) {
            $late = $this->attendance->computeMinutes($log->time_in, $log->time_out, ['grace_minutes' => 0] + $schedule)['minutes_late'];
        }

        $undertime = (int) ($log?->minutes_undertime ?? 0);
        $recomputed = ['minutes_late' => $late, 'minutes_undertime' => $undertime];
        if ($recompute && $log && $log->source !== 'manual' && blank($log->exception_status)) {
            $recomputed = $scheduled ? $this->attendance->computeMinutes($log->time_in, $log->time_out, $schedule)
                : ['minutes_late' => 0, 'minutes_undertime' => 0];
        }

        return [
            'date' => $date,
            'punches' => $pairs,
            'required' => $required,
            'worked' => $worked,
            'late' => $late,
            'undertime' => $undertime,
            'recomputed_late' => $recomputed['minutes_late'],
            'recomputed_undertime' => $recomputed['minutes_undertime'],
            'scheduled' => $scheduled,
            'non_dtr' => $employed && $schedule['non_dtr'],
            'invalid_hours' => $scheduled && ($required <= 0 || substr($schedule['time_in'], 0, 5) >= substr($schedule['time_out'], 0, 5)),
            'has_log' => $log !== null,
            'awol' => $log?->exception_status === 'awol' ? $required : 0,
            'exception' => match ($log?->exception_status) {
                'awol' => 'AWOL', 'adjusted' => 'Reclassified AWOL', default => null
            },
            'is_holiday' => $holiday !== null,
            // A holiday on a day the employee would have worked (employed, not a rest day or Non-DTR date).
            'workday_holiday' => $holiday !== null && $employed && ! $schedule['non_dtr'] && ! $schedule['rest_day'],
            'status' => $holiday?->name ?? match (true) {
                ! $employed => 'Outside employment dates',
                $schedule['non_dtr'] => 'Non-DTR schedule',
                $schedule['rest_day'] => 'Rest day',
                $log === null => 'No DTR entry',
                default => null,
            },
            'remarks' => $log?->remarks,
            'updated' => $log?->source === 'manual',
        ];
    }

    private function punchPairs(?AttendanceLog $log, Collection $punches): Collection
    {
        $dayRecord = collect([['in' => $log?->time_in, 'out' => $log?->time_out]]);
        if ($log?->source !== 'biometric' || $punches->count() < 3
            || $punches->firstWhere('direction', 'in')?->punched_at->format('H:i:s') !== $log->time_in
            || $punches->last(fn (BiometricPunch $punch): bool => $punch->direction === 'out')?->punched_at->format('H:i:s') !== $log->time_out) {
            return $dayRecord;
        }

        $pairs = collect();
        foreach ($punches->chunk(2) as $pair) {
            $in = $pair->first();
            $out = $pair->count() === 2 ? $pair->last() : null;
            if ($in->direction !== 'in' || ($out && $out->direction !== 'out')) {
                return $dayRecord;
            }
            $pairs->push(['in' => $in->punched_at->format('H:i:s'), 'out' => $out?->punched_at->format('H:i:s')]);
        }

        return $pairs;
    }

    private function workMinutes(?string $timeIn, ?string $timeOut, array $schedule): int
    {
        if (! $timeIn || ! $timeOut) {
            return 0;
        }

        $from = Carbon::createFromTimeString($timeIn);
        $through = Carbon::createFromTimeString($timeOut);
        $total = max(0, (int) $from->diffInMinutes($through));
        if ($schedule['break_starts_at'] && $schedule['break_ends_at']) {
            $breakFrom = $from->max(Carbon::createFromTimeString($schedule['break_starts_at']));
            $breakThrough = $through->min(Carbon::createFromTimeString($schedule['break_ends_at']));
            $total -= max(0, (int) $breakFrom->diffInMinutes($breakThrough));
        }

        return max(0, $total);
    }
}
