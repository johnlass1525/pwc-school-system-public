<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\DtrReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DtrDocumentController
{
    public function show(Request $request, Employee $employee, DtrReportService $reports): Response
    {
        abort_unless(Edtr::canAccessScreen('print-dtr'), 403);

        $filters = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'show_weekday' => ['sometimes', 'boolean'],
            'hour_format' => ['sometimes', 'boolean'],
            'show_updated' => ['sometimes', 'boolean'],
            'exceptions_only' => ['sometimes', 'boolean'],
        ]);

        $filters += [
            'employee_id' => $employee->id, 'monthly' => false, 'view_type' => 'detail',
            'show_weekday' => true, 'all_on_one_page' => true,
        ];

        return response()->view('hr::documents.dtr', [
            ...$reports->viewData($filters, $request->user()?->name),
            'employee' => $employee,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request, DtrReportService $reports): Response
    {
        abort_unless(Edtr::canAccessScreen('print-dtr'), 403);
        $filters = $request->query('filters');
        abort_unless(is_array($filters) && isset($filters['from'], $filters['through'], $filters['monthly']), 404);

        return response()->view('hr::documents.dtr', [
            ...$reports->viewData($filters, $request->user()?->name),
            'selectedEmployeeId' => $request->integer('detail_employee') ?: null,
            'autoPrint' => true,
        ])->header('Cache-Control', 'private, no-store');
    }
}
