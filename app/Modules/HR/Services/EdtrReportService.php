<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\EdtrReport;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrWorkSchedule;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeOfficialBusiness;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\Payroll\Models\Overtime;
use App\Modules\Payroll\Models\PayrollLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use OwenIt\Auditing\Models\Audit;

class EdtrReportService
{
    public function __construct(private DtrReportService $dtr) {}

    public function rows(EdtrReport $report, array $filters): LazyCollection
    {
        $from = Carbon::parse($filters['from']);
        $through = Carbon::parse($filters['through']);

        return match ($report) {
            EdtrReport::Holidays => EdtrHoliday::query()->with('group')->whereBetween('holiday_date', [$filters['from'], $filters['through']])
                ->orderBy('holiday_date')->orderBy('id')->lazy()->map(fn (EdtrHoliday $holiday): array => [
                    'date' => $holiday->holiday_date->toDateString(), 'holiday' => $holiday->name,
                    'type' => $holiday->group?->name, 'restricted' => $holiday->restrict_dtr ? 'Yes' : 'No',
                ]),
            EdtrReport::Overtime, EdtrReport::UncreditedOvertime => $this->overtime($report, $filters),
            EdtrReport::Leaves, EdtrReport::UncreditedLeaves => $this->employeeHistory(LeaveRequest::query()->with('leaveType'), $filters)
                ->whereDate('starts_on', '<=', $through)->whereDate('ends_on', '>=', $from)
                ->where('status', $report === EdtrReport::Leaves ? LeaveStatus::Approved->value : LeaveStatus::Pending->value)
                ->orderBy('starts_on')->orderBy('id')->lazy()->map(fn (LeaveRequest $leave): array => $this->employeeRow($leave->employee) + [
                    'period' => $this->period($leave->starts_on, $leave->ends_on), 'type' => $leave->leaveType?->name,
                    'days' => $leave->days, 'status' => $leave->status->getLabel(),
                ]),
            EdtrReport::Deductions => $this->postedLines($filters)->where('absence_deduction', '>', 0)
                ->orderBy('payroll_run_id')->orderBy('id')->lazy()->map(fn (PayrollLine $line): array => $this->employeeRow($line->employee) + [
                    'period' => $this->period($line->run->period_from, $line->run->period_to),
                    'deduction' => number_format((float) $line->absence_deduction, 2),
                ]),
            EdtrReport::LoginTracking => BiometricPunch::query()->with(['enrollment.employee' => fn ($query) => $query->withTrashed(), 'enrollment.employee.department'])
                ->whereHas('enrollment', fn (Builder $query) => $query->whereIn('employee_id', $this->employeeIds($filters)))
                ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $through)->orderBy('punched_at')->orderBy('id')->lazy()
                ->map(fn (BiometricPunch $punch): array => $this->employeeRow($punch->enrollment->employee) + [
                    'at' => $punch->punched_at->format('Y-m-d g:i:s A'), 'direction' => $punch->directionLabel(),
                ]),
            EdtrReport::ChangedSchedules => $this->scheduleChanges($filters, $from, $through),
            default => LazyCollection::make(fn (): iterable => $this->attendanceRows($report, $filters, $from, $through)),
        };
    }

    private function employeeIds(array $filters): Builder
    {
        return Employee::withTrashed()->select('employees.id')
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int|string $id) => $query->whereKey($id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('department_id', $id));
    }

    private function employeeHistory(Builder $query, array $filters): Builder
    {
        return $query->whereIn('employee_id', $this->employeeIds($filters))->with([
            'employee' => fn ($employees) => $employees->withTrashed(),
            'employee.department' => fn ($departments) => $departments->withTrashed(),
        ]);
    }

    private function postedLines(array $filters): Builder
    {
        return $this->employeeHistory(PayrollLine::query(), $filters)->with('run')->whereHas('run', fn (Builder $runs) => $runs
            ->where('type', 'regular')->where('status', 'posted')
            ->whereDate('period_from', '<=', $filters['through'])->whereDate('period_to', '>=', $filters['from']));
    }

    private function overtime(EdtrReport $report, array $filters): LazyCollection
    {
        $entries = $this->employeeHistory(Overtime::query(), $filters)
            ->whereDate('work_date', '>=', $filters['from'])->whereDate('work_date', '<=', $filters['through'])
            ->orderBy('work_date')->orderBy('id')->lazy();

        if ($report === EdtrReport::UncreditedOvertime) {
            $entries = $entries->chunk(100)->flatMap(function (LazyCollection $chunk) use ($filters): iterable {
                $paid = $this->postedLines($filters)->whereIn('employee_id', $chunk->pluck('employee_id')->unique()->all())
                    ->get()->filter(fn (PayrollLine $line): bool => ($line->details['overtime']['hours'] ?? 0) > 0
                        && ($line->details['overtime']['unpaid'] ?? null) === null
                        && collect($line->details['earnings'] ?? [])->contains(fn (array $earning): bool =>
                            str_starts_with($earning['name'] ?? '', 'Overtime (') && ($earning['amount'] ?? 0) > 0))->groupBy('employee_id');

                return $chunk->reject(fn (Overtime $entry): bool => $paid->get($entry->employee_id, collect())->contains(
                    fn (PayrollLine $line): bool => $entry->work_date->betweenIncluded($line->run->period_from, $line->run->period_to),
                ));
            });
        }

        return $entries->map(fn (Overtime $entry): array => $this->employeeRow($entry->employee) + [
            'date' => $entry->work_date->toDateString(), 'hours' => $entry->hours, 'remarks' => $entry->reason,
        ]);
    }

    private function scheduleChanges(array $filters, Carbon $from, Carbon $through): LazyCollection
    {
        $schedules = EdtrWorkSchedule::withTrashed()->select('id')->where(function (Builder $query) use ($filters): void {
            $query->whereIn('employee_id', $this->employeeIds($filters));
            if (blank($filters['employee_id'] ?? null) && blank($filters['department_id'] ?? null)) {
                $query->orWhereNull('employee_id');
            }
        });

        return Audit::query()->where('auditable_type', (new EdtrWorkSchedule)->getMorphClass())->whereIn('auditable_id', $schedules)
            ->where('created_at', '>=', $from)->where('created_at', '<', $through->copy()->addDay())
            ->whereIn('event', ['created', 'updated', 'deleted', 'restored'])->with('user')->latest()->orderByDesc('id')->lazy()->chunk(100)
            ->flatMap(function (LazyCollection $audits): iterable {
                $schedules = EdtrWorkSchedule::withTrashed()->with('employee.department')->whereKey($audits->pluck('auditable_id')->unique()->all())->get()->keyBy('id');

                return $audits->map(function (Audit $audit) use ($schedules): array {
                    $schedule = $schedules[$audit->auditable_id];
                    $fields = array_intersect_key($audit->new_values ?: $audit->old_values, array_flip([
                        'schedule_type', 'weekday', 'starts_on', 'ends_on', 'time_in', 'time_out', 'required_minutes', 'break_starts_at', 'break_ends_at',
                    ]));

                    return $this->employeeRow($schedule->employee, 'School-wide') + [
                        'at' => $audit->created_at->format('Y-m-d g:i A'), 'event' => ucfirst($audit->event),
                        'period' => $this->period($schedule->starts_on, $schedule->ends_on),
                        'schedule' => collect($fields)->map(fn ($value, string $field): string => str_replace('_', ' ', ucfirst($field)).' '.($value ?? '—'))->join(', '),
                        'actor' => $audit->user?->name,
                    ];
                });
            });
    }

    private function attendanceRows(EdtrReport $report, array $filters, Carbon $from, Carbon $through): iterable
    {
        $employees = $this->dtr->employees($filters, $from, $through);
        if ($report === EdtrReport::FacultyExceptions) {
            $employees->where(fn (Builder $query) => $query
                ->whereIn('employment_category', ['Academic Personnel', 'Faculty', 'Teaching Personnel'])
                ->orWhereHas('user.roles', fn (Builder $roles) => $roles->where('name', 'teacher')));
        }
        $recompute = in_array($report, [EdtrReport::Recompute, EdtrReport::RecomputeWithLeave], true);
        $checksAbsences = in_array($report, [EdtrReport::Absences, EdtrReport::WithoutAbsences], true);
        $today = today();

        foreach ($employees->lazy(100)->chunk(100) as $employeesBatch) {
            $batch = $employeesBatch->collect();
            $employeeIds = $batch->pluck('id');
            $leave = ($checksAbsences || $report === EdtrReport::RecomputeWithLeave)
                ? LeaveRequest::query()->whereIn('employee_id', $employeeIds)->where('status', LeaveStatus::Approved->value)
                    ->where('half_day', false)->whereDate('starts_on', '<=', $through)->whereDate('ends_on', '>=', $from)->get()->groupBy('employee_id')
                : collect();
            $business = $checksAbsences
                ? EmployeeOfficialBusiness::query()->whereIn('employee_id', $employeeIds)->where('is_partial_day', false)
                    ->whereDate('starts_on', '<=', $through)->whereDate('ends_on', '>=', $from)->get()->groupBy('employee_id')
                : collect();

            foreach ($this->dtr->build($batch, $from, $through, ['recompute' => $recompute]) as $attendance) {
                $employee = $attendance['employee'];
                $header = $this->employeeRow($employee);
                $rows = $attendance['rows'];
                $employeeLeaves = $leave->get($employee->id, collect());

                if ($recompute || $report === EdtrReport::Adjustments) {
                    foreach ($rows->where($recompute ? 'has_log' : 'updated', true) as $day) {
                        $excused = ! $day['updated'] && $day['exception'] === null && $this->covered($employeeLeaves, $day['date']);
                        $pair = $day['punches']->first();
                        yield $header + [
                            'date' => $day['date']->toDateString(), 'time_in' => $pair['in'], 'time_out' => $day['punches']->last()['out'],
                            'old_late' => $day['late'], 'old_undertime' => $day['undertime'],
                            'late' => $excused ? 0 : $day['recomputed_late'], 'undertime' => $excused ? 0 : $day['recomputed_undertime'],
                            'remarks' => $excused ? 'Approved full-day leave' : ($day['remarks'] ?? $day['exception']),
                        ];
                    }

                    continue;
                }

                $completed = $rows->where('scheduled', true)->filter(fn (array $day): bool => $day['date']->lt($today));
                $absences = $checksAbsences ? $completed->filter(fn (array $day): bool => $day['awol'] > 0 || ($this->hasNoPunches($day)
                    && ! $this->covered($employeeLeaves, $day['date']) && ! $this->covered($business->get($employee->id, collect()), $day['date']))) : collect();
                $totals = $attendance['totals'];
                $extra = $rows->where('scheduled', true)->filter(fn (array $day): bool => $day['worked'] > $day['required']);
                $matching = match ($report) {
                    EdtrReport::NonDtr => $rows->where('non_dtr', true),
                    EdtrReport::Undertime => $rows->where('undertime', '>', 0),
                    EdtrReport::Late => $rows->where('late', '>', 0),
                    EdtrReport::FacultyExceptions => $rows->filter(fn (array $day): bool => $day['late'] > 0 || $day['undertime'] > 0),
                    EdtrReport::ExtraTime => $extra,
                    EdtrReport::MissingOut => $completed->filter(fn (array $day): bool => $day['punches']->contains(
                        fn (array $pair): bool => filled($pair['in']) && blank($pair['out']),
                    )),
                    EdtrReport::Absences => $absences,
                    EdtrReport::WithoutAbsences => $absences->isEmpty() ? $completed : collect(),
                    EdtrReport::PerfectAttendance => $this->perfect($completed) ? $completed : collect(),
                    EdtrReport::InvalidHours => $rows->where('invalid_hours', true),
                    default => $rows->filter(fn (array $day): bool => $employee->employedOn($day['date'])),
                };

                if ($matching->isNotEmpty()) {
                    yield $header + [
                        'days' => $matching->count(), 'dates' => $matching->map(fn (array $day): string => $day['date']->format('M j'))->join(', '),
                        'days_worked' => in_array($report, [EdtrReport::WithoutAbsences, EdtrReport::PerfectAttendance], true)
                            ? $completed->where('worked', '>', 0)->count() : $totals['days_worked'],
                        'required' => number_format($totals['required'] / 60, 2), 'worked' => number_format($totals['worked'] / 60, 2),
                        'late' => $matching->sum('late'), 'undertime' => $matching->sum('undertime'), 'awol' => $matching->sum('awol'),
                        'extra' => $extra->sum(fn (array $day): int => $day['worked'] - $day['required']),
                    ];
                }
            }
        }
    }

    private function covered(Collection $entries, Carbon $date): bool
    {
        return $entries->contains(fn ($entry): bool => $date->betweenIncluded($entry->starts_on, $entry->ends_on));
    }

    private function hasNoPunches(array $day): bool
    {
        return $day['punches']->every(fn (array $pair): bool => blank($pair['in']) && blank($pair['out']));
    }

    private function perfect(Collection $days): bool
    {
        return $days->every(fn (array $day): bool => $day['late'] === 0 && $day['undertime'] === 0 && $day['awol'] === 0
            && $day['worked'] > 0 && $day['punches']->every(fn (array $pair): bool => filled($pair['in']) && filled($pair['out'])));
    }

    private function employeeRow(?Employee $employee, ?string $fallback = null): array
    {
        return ['number' => $employee?->employee_no, 'employee' => $employee?->full_name ?? $fallback, 'office' => $employee?->department?->name];
    }

    private function period(Carbon $from, ?Carbon $through): string
    {
        return $from->toDateString().' – '.($through?->toDateString() ?? 'open');
    }
}
