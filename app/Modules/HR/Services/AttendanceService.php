<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Imports\AttendancePunchesImport;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\Employee;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Daily attendance: one row per employee per day, built from time-clock punches
 * (first punch = time in, last punch = time out) or entered manually.
 */
class AttendanceService
{
    /** Column names accepted for the employee identifier and the punch time (after slugging). */
    private const ID_COLUMNS = ['biometric_id', 'employee_no', 'ac_no', 'user_id', 'enroll_no', 'enrollno', 'emp_no', 'no', 'id'];

    private const DATETIME_COLUMNS = ['date_time', 'datetime', 'timestamp', 'punch_time', 'check_time', 'checktime', 'time'];

    /**
     * @return array{minutes_late: int, minutes_undertime: int}
     */
    public function computeMinutes(?string $timeIn = null, ?string $timeOut = null, ?array $schedule = null): array
    {
        $schedule ??= config('hr.schedule');
        if (($schedule['rest_day'] ?? false) || ($schedule['non_dtr'] ?? false)) {
            return ['minutes_late' => 0, 'minutes_undertime' => 0];
        }
        $start = Carbon::createFromTimeString($schedule['time_in']);
        $end = Carbon::createFromTimeString($schedule['time_out']);
        $actualIn = $timeIn ? Carbon::createFromTimeString($timeIn) : null;
        $actualOut = $timeOut ? Carbon::createFromTimeString($timeOut) : null;
        $requiredMinutes = $schedule['required_minutes'] ?? null;

        $lateAfter = ($requiredMinutes === null ? $start : $end)->copy()->addMinutes($schedule['grace_minutes']);
        $late = $actualIn ? max(0, (int) $lateAfter->diffInMinutes($actualIn)) : 0;
        $undertime = $requiredMinutes === null
            ? ($actualOut ? max(0, (int) $actualOut->diffInMinutes($end)) : 0)
            : $this->flexibleUndertime($actualIn?->max($start), $actualOut, $requiredMinutes, $schedule['break_starts_at'] ?? null, $schedule['break_ends_at'] ?? null);

        return ['minutes_late' => $late, 'minutes_undertime' => $undertime];
    }

    private function flexibleUndertime(?Carbon $start, ?Carbon $end, int $requiredMinutes, ?string $breakStart, ?string $breakEnd): int
    {
        if ($start === null || $end === null) {
            return 0;
        }

        $worked = (int) $start->diffInMinutes($end);
        if ($breakStart !== null && $breakEnd !== null) {
            $overlapStart = $start->max(Carbon::createFromTimeString($breakStart));
            $overlapEnd = $end->min(Carbon::createFromTimeString($breakEnd));
            $worked -= max(0, (int) $overlapStart->diffInMinutes($overlapEnd));
        }

        return max(0, $requiredMinutes - max(0, $worked));
    }

    /** Create or replace a day's record and recompute late / undertime. */
    public function record(Employee $employee, string $date, ?string $timeIn, ?string $timeOut, string $source = 'manual', ?string $remarks = null): AttendanceLog
    {
        if ($timeIn && $timeOut && $timeOut < $timeIn) {
            throw ValidationException::withMessages(['time_out' => 'Time out must be after time in.']);
        }

        $date = Carbon::parse($date)->toDateString();
        $schedule = app(EdtrService::class)->scheduleFor($employee, $date);

        $log = AttendanceLog::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->first()
            ?? new AttendanceLog(['employee_id' => $employee->id, 'work_date' => $date]);

        if ($remarks === null && ! $schedule['non_dtr'] && ($timeIn xor $timeOut)) {
            $field = $timeIn ? 'missing_out' : 'missing_in';
            $remarks = EdtrSetting::valuesFor('late-ut-messages')[$field] ?? ('Missing '.($timeIn ? 'time out' : 'time in'));
        }

        $log->fill([
            'time_in' => $timeIn ? Carbon::parse($timeIn)->format('H:i:s') : null,
            'time_out' => $timeOut ? Carbon::parse($timeOut)->format('H:i:s') : null,
            'source' => $source,
            'remarks' => $remarks,
            'exception_status' => null,
            ...$this->computeMinutes($timeIn, $timeOut, $schedule),
        ])->save();

        return $log;
    }

    /**
     * Import a time-clock export (CSV or Excel) with a header row. Needs an employee column
     * (biometric ID or employee no.) and either one date-time column or separate date and time columns.
     * Days already entered manually are left alone.
     *
     * @return array{punches: int, days: int, skipped_manual: int, unknown_ids: array<int, string>, invalid_rows: int}
     */
    public function import(string $path): array
    {
        $rows = Excel::toCollection(new AttendancePunchesImport, $path)->first() ?? collect();

        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['file' => 'The file has no rows.']);
        }

        $columns = array_keys($rows->first()->toArray());
        $idColumn = collect(self::ID_COLUMNS)->first(fn ($c) => in_array($c, $columns, true));
        $dateTimeColumn = collect(self::DATETIME_COLUMNS)->first(fn ($c) => in_array($c, $columns, true));
        $separate = in_array('date', $columns, true) && in_array('time', $columns, true);

        if (! $idColumn || (! $dateTimeColumn && ! $separate)) {
            throw ValidationException::withMessages(['file' => 'Could not find the columns. Expected an ID column (Biometric ID, Employee No, AC-No, User ID) and a Date/Time column (or Date and Time). Found: '.implode(', ', $columns)]);
        }

        $employees = Employee::query()->get(['id', 'employee_no', 'biometric_id']);
        $byKey = $employees->keyBy(fn ($e) => (string) $e->biometric_id)->forget('')
            ->union($employees->keyBy('employee_no'));

        $unknown = [];
        $invalid = 0;
        $punches = collect();

        foreach ($rows as $row) {
            $key = trim((string) $row[$idColumn]);
            $at = $this->parseDateTime($separate ? [$row['date'], $row['time']] : $row[$dateTimeColumn]);

            if ($key === '' || ! $at) {
                $invalid++;

                continue;
            }
            if (! $byKey->has($key)) {
                $unknown[$key] = true;

                continue;
            }

            $punches->push(['employee_id' => $byKey[$key]->id, 'date' => $at->toDateString(), 'time' => $at->format('H:i:s')]);
        }

        $result = ['punches' => $punches->count(), 'days' => 0, 'skipped_manual' => 0, 'unknown_ids' => array_map('strval', array_keys($unknown)), 'invalid_rows' => $invalid];

        DB::transaction(function () use ($punches, $employees, &$result) {
            $punches->groupBy(fn ($p) => "{$p['employee_id']}|{$p['date']}")->each(function (Collection $day) use ($employees, &$result) {
                $first = $day->first();
                $existing = AttendanceLog::query()->where('employee_id', $first['employee_id'])->whereDate('work_date', $first['date'])->first();

                if ($existing?->source === 'manual') {
                    $result['skipped_manual']++;

                    return;
                }

                $times = $day->pluck('time')
                    ->merge(array_filter([$existing?->time_in, $existing?->time_out]))
                    ->map(fn ($t) => Carbon::parse($t)->format('H:i:s'))
                    ->unique()->sort()->values();

                $this->record(
                    $employees->firstWhere('id', $first['employee_id']),
                    $first['date'],
                    $times->first(),
                    $times->count() > 1 ? $times->last() : null,
                    'biometric',
                );
                $result['days']++;
            });
        });

        return $result;
    }

    private function parseDateTime(mixed $value): ?Carbon
    {
        try {
            if (is_array($value)) {
                [$date, $time] = $value;
                $date = is_numeric($date) ? Carbon::instance(ExcelDate::excelToDateTimeObject($date))->toDateString() : trim((string) $date);
                $time = is_numeric($time) ? Carbon::instance(ExcelDate::excelToDateTimeObject($time))->format('H:i:s') : trim((string) $time);

                return ($date && $time) ? Carbon::parse("{$date} {$time}") : null;
            }

            if (is_numeric($value)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($value));
            }

            return blank($value) ? null : Carbon::parse(trim((string) $value));
        } catch (\Throwable) {
            return null;
        }
    }
}
