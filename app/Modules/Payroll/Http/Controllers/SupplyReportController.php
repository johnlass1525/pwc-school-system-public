<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Filament\Pages\SupplyReports;
use App\Modules\Payroll\Services\SupplyReportService;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SupplyReportController
{
    public function __invoke(Request $request, SupplyReport $report, SupplyReportService $reports): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->canAccessPanel(Filament::getPanel('admin'))
            && SupplyReports::canAccessReport($report, $actor), 403);

        $filters = Validator::validate($request->query(), $report->filterRules());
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

        return response()->view('hr::documents.hr-report', [
            'title' => $report->label(),
            'columns' => $columns,
            'rows' => $reports->query($report, $filters, $actor)->lazy(500)->map(fn (Model $record): array => $reports->row($record, $fields)),
            'filterLabels' => $filterLabels,
        ])->header('Cache-Control', 'private, no-store');
    }
}
