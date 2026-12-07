<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\EdtrScheduleType;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\EdtrWorkSchedule;
use App\Modules\HR\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EdtrService
{
    /** @return array{time_in: string, time_out: string, grace_minutes: int, rest_day: bool, non_dtr: bool, required_minutes: ?int, break_starts_at: ?string, break_ends_at: ?string} */
    public function scheduleFor(Employee $employee, string $date): array
    {
        $defaults = config('hr.schedule');
        $weekday = Carbon::parse($date)->dayOfWeekIso;
        $schedules = EdtrWorkSchedule::query()
            ->where(fn ($query) => $query->where('employee_id', $employee->id)->orWhereNull('employee_id'))
            ->where('starts_on', '<=', $date)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
            ->where(fn ($query) => $query->whereNull('weekday')->orWhere('weekday', $weekday))
            ->orderByRaw('CASE WHEN employee_id IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN employee_id IS NOT NULL AND weekday IS NULL AND starts_on = ends_on THEN 0 ELSE 1 END')
            ->latest('starts_on')->latest('id');
        $assignment = $schedules->first();
        $hours = $assignment?->schedule_type === EdtrScheduleType::Regular
            ? (clone $schedules)->whereNull('employee_id')->first()
            : $assignment;
        $settings = EdtrSetting::valuesFor('dtr-settings');
        $withoutGrace = EdtrSetting::valuesFor('without-grace')['employee_ids'] ?? [];
        $restDays = EdtrSetting::valuesFor('rest-days')['days'] ?? [];

        return [
            'time_in' => $hours?->time_in ?? $defaults['time_in'],
            'time_out' => $hours?->time_out ?? $defaults['time_out'],
            'grace_minutes' => in_array((string) $employee->id, array_map('strval', $withoutGrace), true)
                ? 0
                : (int) ($settings['grace_minutes'] ?? $defaults['grace_minutes']),
            'rest_day' => ! $assignment?->employee_id && in_array(
                (string) $weekday,
                array_map('strval', $restDays),
                true,
            ),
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

    public function copyHolidays(int $fromYear, int $toYear): int
    {
        return DB::transaction(function () use ($fromYear, $toYear): int {
            $copied = 0;
            $holidays = EdtrHoliday::query()->whereBetween('holiday_date', ["{$fromYear}-01-01", "{$fromYear}-12-31"])->get();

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
