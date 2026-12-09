<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\EdtrScheduleType;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\EdtrWorkSchedule;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EdtrService
{
    /** @return array{time_in: string, time_out: string, grace_minutes: int, rest_day: bool, non_dtr: bool, required_minutes: ?int, break_starts_at: ?string, break_ends_at: ?string} */
    public function scheduleFor(Employee $employee, string $date): array
    {
        $weekday = Carbon::parse($date)->dayOfWeekIso;
        $schedules = $this->orderedSchedules()
            ->where(fn ($query) => $query->where('employee_id', $employee->id)->orWhereNull('employee_id'))
            ->where('starts_on', '<=', $date)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
            ->where(fn ($query) => $query->whereNull('weekday')->orWhere('weekday', $weekday));
        $assignment = $schedules->first();
        $schoolHours = $assignment?->schedule_type === EdtrScheduleType::Regular
            ? (clone $schedules)->whereNull('employee_id')->first()
            : null;

        return $this->resolveHours($employee->id, $weekday, $assignment, $schoolHours, $this->scheduleSettings());
    }

    /** @param  Collection<int, Employee>  $employees
     * @param  Collection<int, Carbon>  $dates
     */
    public function schedulesForReport(Collection $employees, Collection $dates): array
    {
        if ($employees->isEmpty() || $dates->isEmpty()) {
            return [];
        }

        $settings = $this->scheduleSettings();
        $schedules = $this->orderedSchedules()
            ->where(fn (Builder $query): Builder => $query->whereIn('employee_id', $employees->pluck('id'))->orWhereNull('employee_id'))
            ->where('starts_on', '<=', $dates->last()->toDateString())
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $dates->first()->toDateString()))
            ->get()->groupBy('employee_id');
        $schoolSchedules = $schedules->get('', collect());
        $resolveForDate = fn (Collection $candidates, Carbon $date): ?EdtrWorkSchedule => $candidates->first(
            fn (EdtrWorkSchedule $schedule): bool => ($schedule->weekday === null || $schedule->weekday === $date->dayOfWeekIso)
                && $schedule->starts_on->lte($date) && ($schedule->ends_on === null || $schedule->ends_on->gte($date))
        );

        $report = [];
        foreach ($dates as $date) {
            $schoolHours = $resolveForDate($schoolSchedules, $date);
            foreach ($employees as $employee) {
                $assignment = $resolveForDate($schedules->get($employee->id, collect()), $date) ?? $schoolHours;
                $report[$employee->id][$date->toDateString()] = $this->resolveHours($employee->id, $date->dayOfWeekIso, $assignment, $schoolHours, $settings);
            }
        }

        return $report;
    }

    private function orderedSchedules(): Builder
    {
        return EdtrWorkSchedule::query()
            ->orderByRaw('CASE WHEN employee_id IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN employee_id IS NOT NULL AND weekday IS NULL AND starts_on = ends_on THEN 0 ELSE 1 END')
            ->latest('starts_on')->latest('id');
    }

    private function scheduleSettings(): array
    {
        return [
            'grace_minutes' => (int) (EdtrSetting::valuesFor('dtr-settings')['grace_minutes'] ?? config('hr.schedule.grace_minutes')),
            'without_grace' => array_map('strval', EdtrSetting::valuesFor('without-grace')['employee_ids'] ?? []),
            'rest_days' => array_map('strval', EdtrSetting::valuesFor('rest-days')['days'] ?? []),
        ];
    }

    private function resolveHours(int $employeeId, int $weekday, ?EdtrWorkSchedule $assignment, ?EdtrWorkSchedule $schoolHours, array $settings): array
    {
        $defaults = config('hr.schedule');
        $hours = $assignment?->schedule_type === EdtrScheduleType::Regular ? $schoolHours : $assignment;

        return [
            'time_in' => $hours?->time_in ?? $defaults['time_in'],
            'time_out' => $hours?->time_out ?? $defaults['time_out'],
            'grace_minutes' => in_array((string) $employeeId, $settings['without_grace'], true) ? 0 : $settings['grace_minutes'],
            'rest_day' => ! $assignment?->employee_id && in_array((string) $weekday, $settings['rest_days'], true),
            'non_dtr' => $assignment?->schedule_type === EdtrScheduleType::NonDtr,
            'required_minutes' => $assignment?->schedule_type === EdtrScheduleType::Flexible ? $assignment->required_minutes : null,
            'break_starts_at' => $assignment?->break_starts_at,
            'break_ends_at' => $assignment?->break_ends_at,
        ];
    }

    /**
     * @param  list<int>  $employeeIds
     * @param  array{starts_on: string, ends_on: ?string, time_in: ?string, time_out: ?string, schedule_type?: string, break_starts_at?: ?string, break_ends_at?: ?string, required_minutes?: ?int}  $schedule
     * @param  list<int|null>  $weekdays
     */
    public function assignSchedules(array $employeeIds, array $schedule, array $weekdays = [null], bool $closePrevious = false): void
    {
        $schedule += ['schedule_type' => EdtrScheduleType::Fixed->value, 'break_starts_at' => null, 'break_ends_at' => null, 'required_minutes' => null];
        foreach (['time_in', 'time_out', 'break_starts_at', 'break_ends_at'] as $field) {
            $schedule[$field] = $schedule[$field] === null ? null : Carbon::createFromTimeString($schedule[$field])->format('H:i:s');
        }

        DB::transaction(function () use ($employeeIds, $schedule, $weekdays, $closePrevious) {
            $employees = Employee::query()->whereKey($employeeIds)->orderBy('id')->lockForUpdate()->get(['id']);
            if ($employees->count() !== count($employeeIds)) {
                throw ValidationException::withMessages(['employee_ids' => 'Choose existing employees for this assignment.']);
            }

            foreach ($employees as $employee) {
                if ($closePrevious) {
                    EdtrWorkSchedule::query()->where('employee_id', $employee->id)
                        ->where('starts_on', '<', $schedule['starts_on'])
                        ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $schedule['starts_on']))
                        ->lockForUpdate()->get()->each->update([
                            'ends_on' => Carbon::parse($schedule['starts_on'])->subDay()->toDateString(),
                        ]);
                }

                foreach ($weekdays as $weekday) {
                    EdtrWorkSchedule::query()->firstOrCreate(['employee_id' => $employee->id, 'weekday' => $weekday, ...$schedule]);
                }
            }
        });
    }

    public function closeSchedule(EdtrWorkSchedule $schedule, string $through): void
    {
        DB::transaction(function () use ($schedule, $through) {
            $current = EdtrWorkSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            $end = Carbon::parse($through);
            if ($end->lt($current->starts_on) || ($current->ends_on && $end->gt($current->ends_on))) {
                throw ValidationException::withMessages(['ends_on' => 'Choose a date within the schedule’s effective period.']);
            }

            $current->update(['ends_on' => $through]);
        });
    }

    /** @param array{name: string, group_id: int|null, restrict_dtr: bool} $attributes */
    public function addHolidayRange(Carbon $from, Carbon $through, array $attributes): int
    {
        if ($through->lt($from)) {
            throw ValidationException::withMessages(['holiday_date' => 'The start date must be on or before the end date.']);
        }

        try {
            return DB::transaction(function () use ($from, $through, $attributes): int {
                $existing = EdtrHoliday::withTrashed()
                    ->whereBetween('holiday_date', [$from->toDateString(), $through->toDateString()])
                    ->orderBy('holiday_date')->first();

                if ($existing) {
                    throw ValidationException::withMessages([
                        'holiday_date' => 'A holiday already exists on '.$existing->holiday_date->format('M j, Y').'. Edit or restore that date, or choose a different range.',
                    ]);
                }

                $count = 0;
                foreach ($from->daysUntil($through) as $date) {
                    EdtrHoliday::query()->create(['holiday_date' => $date->toDateString(), ...$attributes]);
                    $count++;
                }

                return $count;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'holiday_date' => 'A holiday in this range was saved by someone else. Review the holiday list and choose a different range.',
            ]);
        }
    }

    public function copyHolidays(int $fromYear, int $toYear): int
    {
        return DB::transaction(function () use ($fromYear, $toYear): int {
            $copied = 0;
            $holidays = EdtrHoliday::query()->forYear($fromYear)->get();

            foreach ($holidays as $holiday) {
                $month = $holiday->holiday_date->month;
                $day = $holiday->holiday_date->day;
                if (! checkdate($month, $day, $toYear)) {
                    continue;
                }

                $copy = EdtrHoliday::withTrashed()->firstOrCreate(
                    ['holiday_date' => sprintf('%04d-%02d-%02d', $toYear, $month, $day)],
                    $holiday->only('name', 'group_id', 'restrict_dtr'),
                );
                $copied += (int) $copy->wasRecentlyCreated;
            }

            return $copied;
        });
    }

    public function recordAwol(int $employeeId, string $date, string $reason): void
    {
        $log = AttendanceLog::query()->whereDate('work_date', $date)->firstOrCreate(['employee_id' => $employeeId], [
            'work_date' => $date,
            'exception_status' => 'awol',
            'source' => 'manual',
            'remarks' => $reason,
        ]);

        if (! $log->wasRecentlyCreated) {
            throw ValidationException::withMessages(['work_date' => 'An attendance record already exists for this employee and date.']);
        }
    }

    public function classifyAwol(AttendanceLog $log, int $late, int $undertime, string $reason): void
    {
        DB::transaction(function () use ($log, $late, $undertime, $reason) {
            $current = AttendanceLog::query()->lockForUpdate()->findOrFail($log->id);
            if ($current->exception_status !== 'awol' || $current->time_in || $current->time_out || ($late + $undertime) === 0) {
                throw ValidationException::withMessages(['minutes_late' => 'Select an AWOL entry and enter late or undertime minutes.']);
            }

            $current->update([
                'exception_status' => 'adjusted',
                'minutes_late' => $late,
                'minutes_undertime' => $undertime,
                'source' => 'manual',
                'remarks' => $reason,
            ]);
        });
    }
}
