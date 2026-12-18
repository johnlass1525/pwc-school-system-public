<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\SecurityDutyHoliday;
use App\Modules\HR\Models\SecurityDutySchedule;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Models\SecurityOvertimeApproval;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use mysqli;

class SecurityDutyImportService
{
    public function import(mysqli $legacy, bool $dryRun): array
    {
        $tables = [
            'guard_maintenance_schedule' => 'assignments',
            'guard_schedule' => 'shifts',
            'guard_maintenance_holidays' => 'holidays',
            'guard_overtime' => 'overtime',
        ];
        $records = [];
        foreach ($tables as $table => $name) {
            $fields = match ($name) {
                'assignments' => 'schedule_id, gm_id, time_in, time_out, start_date, end_date',
                'shifts' => 'schedule_id, schedule_name, start_time, end_time, monthly_salary, daily_salary, hourly_salary, early_login_minutes, is_graveyard, status',
                'holidays' => 'holiday_id, description, date_from, date_to',
                'overtime' => 'overtime_id, gm_id, time_in_id, time_out_id, time_in, time_out, regular_hours, overtime_hours, hourly_salary, overtime_pay, status, approved_by, approved_at, remarks',
            };
            $records[$name] = $legacy->query("SELECT {$fields} FROM {$table}")->fetch_all(MYSQLI_ASSOC);
        }

        $people = SecurityMaintenancePerson::withTrashed()->whereNotNull('legacy_guard_id')->pluck('id', 'legacy_guard_id');
        $counts = ['assignments' => 0, 'shifts' => 0, 'holidays' => 0, 'overtime' => 0, 'unmatched' => 0];
        foreach (['assignments', 'overtime'] as $kind) {
            $matched = array_filter($records[$kind], fn (array $record): bool => $people->has($record['gm_id']));
            $counts['unmatched'] += count($records[$kind]) - count($matched);
            $records[$kind] = $matched;
        }
        foreach ($records as $kind => $rows) {
            $counts[$kind] = count($rows);
        }
        if ($dryRun) {
            return $counts;
        }

        DB::transaction(function () use ($people, $records): void {
            foreach ($records['shifts'] as $shift) {
                SecurityDutySchedule::withTrashed()->firstOrCreate(['legacy_key' => 'shift:'.$shift['schedule_id']], [
                    'name' => $shift['schedule_name'], 'starts_at' => $shift['start_time'], 'ends_at' => $shift['end_time'],
                    'monthly_rate' => $shift['monthly_salary'], 'daily_rate' => $shift['daily_salary'], 'hourly_rate' => $shift['hourly_salary'],
                    'early_minutes' => (int) $shift['early_login_minutes'], 'graveyard' => (bool) $shift['is_graveyard'],
                    'is_active' => (bool) $shift['status'],
                ]);
            }
            foreach ($records['assignments'] as $schedule) {
                SecurityDutySchedule::withTrashed()->firstOrCreate(['legacy_key' => 'assignment:'.$schedule['schedule_id']], [
                    'personnel_id' => $people[$schedule['gm_id']], 'name' => 'Individual schedule',
                    'starts_at' => $schedule['time_in'], 'ends_at' => $schedule['time_out'],
                    'effective_from' => $schedule['start_date'], 'effective_through' => $schedule['end_date'],
                ]);
            }
            foreach ($records['holidays'] as $holiday) {
                SecurityDutyHoliday::withTrashed()->firstOrCreate(['legacy_id' => $holiday['holiday_id']], [
                    'name' => $holiday['description'], 'starts_on' => $holiday['date_from'], 'ends_on' => $holiday['date_to'],
                ]);
            }
            foreach ($records['overtime'] as $approval) {
                SecurityOvertimeApproval::query()->firstOrCreate(['legacy_id' => $approval['overtime_id']], [
                    'personnel_id' => $people[$approval['gm_id']],
                    'time_in_key' => 'legacy:'.$approval['time_in_id'], 'time_out_key' => 'legacy:'.$approval['time_out_id'],
                    'time_in' => $approval['time_in'], 'time_out' => $approval['time_out'],
                    'regular_minutes' => $this->minutes($approval['regular_hours']),
                    'overtime_minutes' => $this->minutes($approval['overtime_hours']),
                    'hourly_rate' => $approval['hourly_salary'], 'amount' => $approval['overtime_pay'],
                    'status' => $approval['status'], 'legacy_approver' => $approval['approved_by'],
                    'approved_at' => $approval['approved_at'], 'remarks' => $approval['remarks'],
                ]);
            }
        }, attempts: 3);

        return $counts;
    }

    private function minutes(string $hours): int
    {
        return BigDecimal::of($hours)->multipliedBy(60)->toScale(0, RoundingMode::HalfUp)->toInt();
    }
}
