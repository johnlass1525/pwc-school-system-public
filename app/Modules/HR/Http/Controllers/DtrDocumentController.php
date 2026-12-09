<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\DtrReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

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

        $from = Carbon::parse($filters['from']);
        $through = Carbon::parse($filters['through']);
        $filters += ['monthly' => false, 'view_type' => 'detail', 'show_weekday' => true];
        $employees = $reports->employees(['employee_id' => $employee->id], $from, $through)->get();
        $settings = EdtrSetting::valuesFor('dtr-settings');

        return response()->view('hr::documents.dtr', [
            'employee' => $employee, 'filters' => $filters, 'from' => $from, 'through' => $through, 'pagination' => null,
            'reports' => $reports->build($employees, $from, $through, $filters),
            'clockFormat' => ($settings['time_format'] ?? '12') === '24' ? 'H:i' : 'g:i A',
            'showRemarks' => $settings['show_remarks'] ?? true,
            'printedBy' => $request->user()?->name,
        ])->header('Cache-Control', 'private, no-store');
    }
}
