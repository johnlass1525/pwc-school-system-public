<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Exports\SupplyReportExport;
use App\Modules\Payroll\Filament\Pages\SupplyReports;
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
            'Through' => $filters['through'] ?? null,
        ]);
        foreach ($reports->optionFilters($report, $actor) as $key => $filter) {
            if (isset($filters[$key])) {
                $filterLabels[$filter['label']] = $filter['options'][$filters[$key]] ?? (string) $filters[$key];
            }
        }
        $fields = $reports->fields($report);
        $columns = collect(array_keys($fields))->mapWithKeys(fn (string $label): array => [Str::slug($label, '_') => $label])->all();

        $query = $reports->query($report, $filters, $actor);

        return response()->view('hr::documents.hr-report', [
            'title' => $report->label(),
            'columns' => $columns,
            'rows' => $query->lazy(500)
                ->map(fn (Model $record): array => $reports->row($record, $fields, $report->currencyColumn())),
            'filterLabels' => $filterLabels,
            'reportTotals' => $totals->calculate($report, $query),
            'compactTable' => true,
            'compactColumnWidths' => [],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function excel(Request $request, SupplyReport $report, SupplyReportService $reports): BinaryFileResponse
    {
        [$actor, $filters] = $this->validatedReport($request, $report);

        return Excel::download(
            new SupplyReportExport($reports, $report, $filters, $actor),
            $report->value.'-'.today()->toDateString().'.xlsx',
            headers: ['Cache-Control' => 'no-store'],
        )->setPrivate();
    }

    /** @return array{User, array<string, mixed>} */
    private function validatedReport(Request $request, SupplyReport $report): array
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->canAccessPanel(Filament::getPanel('admin'))
            && SupplyReports::canAccessReport($report, $actor), 403);

        return [$actor, Validator::validate($request->query(), $report->filterRules())];
    }
}
