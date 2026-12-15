<?php

namespace App\Modules\HR\Enums;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

enum EdtrReport: string
{
    case Recompute = 'recompute-all';
    case RecomputeWithLeave = 'recompute-with-leave';
    case PrintDtr = 'view-print-dtr';
    case Overtime = 'view-print-overtime';
    case Holidays = 'list-of-holidays';
    case NonDtr = 'non-dtr-employees';
    case Adjustments = 'edtr-adjustments';
    case Undertime = 'employee-undertime';
    case Late = 'employee-late';
    case FacultyExceptions = 'faculty-late-or-undertime';
    case ExtraTime = 'employee-extra-time';
    case MissingOut = 'employee-missing-time-out';
    case Absences = 'employee-absences';
    case Deductions = 'employee-deductions';
    case Leaves = 'employee-leaves';
    case UncreditedLeaves = 'uncredited-leaves';
    case UncreditedOvertime = 'uncredited-overtime';
    case WithoutAbsences = 'employees-without-absences';
    case PerfectAttendance = 'perfect-attendance';
    case EmployeeDtr = 'employee-edtr';
    case InvalidHours = 'employees-without-valid-working-hours';
    case IndividualMonthly = 'individual-monthly-attendance';
    case Monthly = 'monthly-attendance';
    case LoginTracking = 'employee-login-tracking';
    case ChangedSchedules = 'changed-schedules';

    public function label(): string
    {
        return match ($this) {
            self::Recompute => 'Recompute All',
            self::RecomputeWithLeave => 'Recompute Late and Undertime With Leave',
            self::PrintDtr => 'View / Print DTR',
            self::Overtime => 'View / Print Overtime',
            self::Holidays => 'List of Holidays',
            self::NonDtr => 'Non-DTR Employees',
            self::Adjustments => 'Summary of EDTR Adjustments',
            self::Undertime => 'Summary of Employees with Undertime Record',
            self::Late => 'Summary of Employees with Late Time-in Record',
            self::FacultyExceptions => 'Summary of Faculty with Late or Undertime',
            self::ExtraTime => 'Summary of Employees with Extra Time Record',
            self::MissingOut => 'Summary of Employees with Lacking Time Out Record',
            self::Absences => 'Summary of Employees with Absences',
            self::Deductions => 'Summary of Employees with Deductions',
            self::Leaves => 'Summary of Employee Leaves',
            self::UncreditedLeaves => 'Summary of Uncredited Leaves',
            self::UncreditedOvertime => 'Summary of Uncredited Overtime',
            self::WithoutAbsences => 'Summary of Employees without Absences',
            self::PerfectAttendance => 'Perfect Attendance',
            self::EmployeeDtr => 'Summary of Employees Edtr',
            self::InvalidHours => 'Summary of Employees Without Valid Working Hours',
            self::IndividualMonthly => 'Individual Monthly Report of Employee’s Attendance',
            self::Monthly => 'Monthly Report of Employee’s Attendance',
            self::LoginTracking => 'Employee Login Tracking',
            self::ChangedSchedules => 'Changed Schedules',
        };
    }

    public function dtrFormat(): bool
    {
        return in_array($this, [self::PrintDtr, self::IndividualMonthly, self::Monthly], true);
    }

    public function permissionKey(): string
    {
        return $this->dtrFormat() ? 'hr.edtr.print-dtr' : 'hr.edtr.reports.'.$this->value;
    }

    /** @return list<string> */
    public function abilities(): array
    {
        return ['hr.view', 'hr.manage', 'hr.attendance', ...($this === self::Deductions ? ['payroll.view'] : [])];
    }

    /** @return array<string, string> */
    public function columns(): array
    {
        if ($this === self::Holidays) {
            return ['date' => 'Date', 'holiday' => 'Holiday', 'type' => 'Type', 'restricted' => 'Restricted DTR'];
        }

        return ['number' => 'Employee ID', 'employee' => 'Employee', 'office' => 'Office / department'] + match ($this) {
            self::Recompute, self::RecomputeWithLeave => [
                'date' => 'Date', 'old_late' => 'Recorded late (min)', 'late' => 'Recomputed late (min)',
                'old_undertime' => 'Recorded undertime (min)', 'undertime' => 'Recomputed undertime (min)', 'remarks' => 'Remarks',
            ],
            self::Adjustments => ['date' => 'Date', 'time_in' => 'Time in', 'time_out' => 'Time out', 'late' => 'Late (min)', 'undertime' => 'Undertime (min)', 'remarks' => 'Remarks'],
            self::Overtime, self::UncreditedOvertime => ['date' => 'Date', 'hours' => 'Approved hours', 'remarks' => 'Reason'],
            self::NonDtr => ['days' => 'Days with Non-DTR schedule', 'dates' => 'Dates'],
            self::Undertime => ['days' => 'Days with undertime', 'undertime' => 'Undertime (min)'],
            self::Late => ['days' => 'Days late', 'late' => 'Late (min)'],
            self::FacultyExceptions => ['late' => 'Late (min)', 'undertime' => 'Undertime (min)'],
            self::ExtraTime => ['days' => 'Days with extra time', 'extra' => 'Extra time (min)'],
            self::MissingOut => ['days' => 'Days without time out', 'dates' => 'Dates'],
            self::Absences => ['days' => 'Absence days', 'awol' => 'Recorded AWOL (min)', 'dates' => 'Dates'],
            self::Deductions => ['period' => 'Payroll period', 'deduction' => 'Posted attendance deduction (₱)'],
            self::Leaves, self::UncreditedLeaves => ['period' => 'Leave dates', 'type' => 'Leave type', 'days' => 'Request days', 'status' => 'Status'],
            self::WithoutAbsences, self::PerfectAttendance => ['days' => 'Completed scheduled days', 'days_worked' => 'Days with recorded work'],
            self::InvalidHours => ['days' => 'Days with invalid hours', 'dates' => 'Dates'],
            self::LoginTracking => ['at' => 'Punch time', 'direction' => 'Direction'],
            self::ChangedSchedules => ['at' => 'Changed at', 'event' => 'Change', 'period' => 'Effective period', 'schedule' => 'Schedule', 'actor' => 'Changed by'],
            default => [
                'days_worked' => 'Days worked', 'required' => 'Required hours', 'worked' => 'Worked hours',
                'late' => 'Late (min)', 'undertime' => 'Undertime (min)', 'awol' => 'Recorded AWOL (min)',
            ],
        };
    }

    public function description(): ?string
    {
        return match ($this) {
            self::Recompute => 'Preview the late and undertime minutes calculated from recorded punches and effective working hours. Manual corrections are kept.',
            self::RecomputeWithLeave => 'Preview the recalculated minutes with approved full-day leave excluded. Manual corrections are kept.',
            self::FacultyExceptions => 'Includes employees in academic or teaching categories and employees linked to a Teacher account.',
            self::ExtraTime => 'Shows recorded work beyond the scheduled hours on workdays.',
            self::Absences, self::WithoutAbsences => 'Uses recorded AWOL and past workdays without punches. Approved full-day leave and full-day official business are excluded from missed-punch absences.',
            self::Deductions => 'Shows attendance deductions from posted regular payroll for cut-offs overlapping the selected dates.',
            self::UncreditedLeaves => 'Shows pending applications awaiting approval before they count as used leave.',
            self::UncreditedOvertime => 'Shows approved overtime that has yet to be paid in a posted payroll run.',
            self::PerfectAttendance => 'Every completed scheduled day must have both punches, with no lateness, undertime, or recorded AWOL.',
            self::InvalidHours => 'Checks effective working hours on scheduled days, including the school-wide defaults.',
            self::LoginTracking => 'Lists actual employee kiosk punches for the selected work dates.',
            self::ChangedSchedules => 'Filters schedule audit events by the date they were recorded.',
            default => null,
        };
    }

    /** @return array{from: string, through: string} */
    public static function defaults(): array
    {
        return ['from' => today()->startOfMonth()->toDateString(), 'through' => today()->toDateString()];
    }

    /** @return array<string, mixed> */
    public function filters(array $input): array
    {
        $rules = ['from' => ['required', 'date_format:Y-m-d'], 'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']];
        if ($this !== self::Holidays) {
            $rules += ['employee_id' => ['nullable', 'integer', 'exists:employees,id'], 'department_id' => ['nullable', 'integer', 'exists:departments,id']];
        }

        $filters = Validator::validate(array_replace(self::defaults(), $input), $rules);
        if (Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['through'])) > 365) {
            throw ValidationException::withMessages(['through' => 'Choose a period of up to 366 days.']);
        }

        return $filters;
    }
}
