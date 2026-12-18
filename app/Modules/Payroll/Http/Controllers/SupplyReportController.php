<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Exports\SupplyReportExport;
use App\Modules\Payroll\Filament\Pages\SupplyReports;
use App\Modules\Payroll\Services\SupplyPeriodReportService;
use App\Modules\Payroll\Services\SupplyReportService;
use App\Modules\Payroll\Services\SupplyReportTotals;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupplyReportController
{
    public function __invoke(Request $request, SupplyReport $report, SupplyReportService $reports, SupplyReportTotals $totals): Response
    {
        [$actor, $filters] = $this->validatedReport($request, $report);
        $filterLabels = array_filter([
            'From' => $filters['from'] ?? null,
            ($report->isDateRange() ? 'To' : 'Through') => $filters['through'] ?? null,
        ]);
        foreach ($reports->optionFilters($report, $actor) as $key => $filter) {
            if (isset($filters[$key])) {
                $filterLabels[$filter['label']] = $filter['options'][$filters[$key]] ?? (string) $filters[$key];
            }
        }
        $fields = $reports->fields($report, $filters);
        $columns = collect(array_keys($fields))->mapWithKeys(fn (string $label): array => [Str::slug($label, '_') => $label])->all();

        if ($report->isSummary()) {
            $summary = app(SupplyPeriodReportService::class)->summary($report, $filters, $actor);
            if ($report->isQuarterly()) {
                $filterLabels['Year'] = $filters['year'];
                $filterLabels['Quarter'] = SupplyReport::QUARTERS[$filters['quarter']];
            } elseif ($report->isSemiannual()) {
                $filterLabels['Year'] = $filters['year'];
                $filterLabels['Half'] = SupplyReport::HALVES[$filters['half']];
            } elseif (! $report->isDateRange()) {
                $filterLabels[$report->isYearly() ? 'Year' : 'Month'] = $report->periodLabel($filters);
            }
            $rows = array_map(fn (array $row): array => $reports->summaryDisplayRow($report, $row, $fields), $summary['rows']);
            $reportTotals = $report->hasMonthColumns() ? null : $summary['totals'];
        } else {
            $query = $reports->query($report, $filters, $actor);
            $rows = $query->lazy(500)->map(fn (Model $record): array => $reports->row($record, $fields, $report->currencyColumn()));
            $reportTotals = $totals->calculate($report, $query);
        }

        return response()->view('hr::documents.hr-report', [
            'title' => $report->label(),
            'columns' => $columns,
            'reportColumnGroups' => $report->isDateRange() ? $reports->dateRangeColumnGroups($columns) : null,
            'rows' => $rows,
            'filterLabels' => $filterLabels,
            'reportTotals' => $reportTotals,
            'reportTotalsTitle' => $report->totalsTitle($filters),
            'compactTable' => true,
            'compactColumnWidths' => match (true) {
                $report->isQuarterly() => [28, 8, 15, 15, 15, 19],
                $report->isSemiannual() => [24, 8, 9, 9, 9, 9, 9, 9, 14],
                default => [],
            },
            'wideReportTable' => $report->isYearly() || $report->isDateRange(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function excel(Request $request, SupplyReport $report, SupplyReportService $reports): BinaryFileResponse
    {
        [$actor, $filters] = $this->validatedReport($request, $report);

        $period = $report->downloadPeriod($filters);

        return Excel::download(
            new SupplyReportExport($reports, $report, $filters, $actor),
            $report->value.'-'.$period.'.xlsx',
            headers: ['Cache-Control' => 'no-store'],
        )->setPrivate();
    }

    /** @return array{User, array<string, mixed>} */
    private function validatedReport(Request $request, SupplyReport $report): array
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->canAccessPanel(Filament::getPanel('admin'))
            && SupplyReports::canAccessReport($report, $actor), 403);

        $filters = array_replace($report->defaultFilters(), $request->query());

        return [$actor, Validator::validate($filters, $report->filterRules())];
    }
}
