<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Enums\EdtrReport;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Filament\Pages\EdtrReports;
use App\Modules\HR\Filament\Pages\HrReports;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Services\EdtrReportService;
use App\Modules\HR\Services\HrReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class HrReportController
{
    public function holidays(int $year): Response
    {
        abort_unless(Edtr::canAccessScreen('holidays'), 403);
        abort_unless($year >= 1900 && $year <= 9999, 404);

        $holidays = EdtrHoliday::query()->forYear($year)->with('group')->orderBy('holiday_date')->get();

        return response()->view('hr::documents.hr-report', [
            'title' => 'List of Holidays',
            'filterLabels' => ['Year' => $year],
            'columns' => [
                'name' => 'Holiday', 'date' => 'Date', 'type' => 'Type of holiday', 'restriction' => 'Restricted date',
            ],
            'rows' => $holidays->map(fn (EdtrHoliday $holiday): array => [
                'name' => $holiday->name,
                'date' => $holiday->holiday_date->format('M j, Y'),
                'type' => $holiday->group?->name,
                'restriction' => $holiday->restrict_dtr ? 'Yes' : 'No',
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, HrReport $report, HrReportService $reports): Response
    {
        abort_unless(HrReports::canAccessReport($report), 403);
        $filters = Validator::validate(array_replace($report->defaults(), $request->query()), $report->filterRules());

        return response()->view('hr::documents.hr-report', [
            'title' => $report->label(),
            'columns' => $report->columns(),
            'rows' => $reports->rows($report, $filters),
            'filterLabels' => $this->filterLabels($filters),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function edtr(Request $request, EdtrReport $report, EdtrReportService $reports): Response
    {
        abort_if($report->dtrFormat(), 404);
        abort_unless(EdtrReports::canAccessReport($report), 403);
        $filters = $report->filters($request->query());

        return response()->view('hr::documents.hr-report', [
            'title' => $report->label(),
            'columns' => $report->columns(),
            'rows' => $reports->rows($report, $filters),
            'filterLabels' => $this->filterLabels($filters),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, string> */
    private function filterLabels(array $filters): array
    {
        return array_filter([
            'Office / department' => isset($filters['department_id']) ? Department::withTrashed()->find($filters['department_id'])?->name : null,
            'Employee' => isset($filters['employee_id']) ? Employee::withTrashed()->find($filters['employee_id'])?->full_name : null,
            'Direct supervisor' => isset($filters['supervisor_id']) ? Employee::withTrashed()->find($filters['supervisor_id'])?->full_name : null,
            'From' => $filters['from'] ?? null,
            'Through' => $filters['through'] ?? null,
            'Leave year' => isset($filters['year']) ? LeaveInterval::label((int) $filters['year']) : null,
            'Leave type' => isset($filters['leave_type_id']) ? LeaveType::withTrashed()->find($filters['leave_type_id'])?->name : null,
            'Status' => isset($filters['status']) ? LeaveStatus::from($filters['status'])->getLabel() : null,
        ]);
    }
}
