<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class DtrDocumentController
{
    public function show(Request $request, Employee $employee): Response
    {
        abort_unless(Edtr::canAccessScreen('print-dtr'), 403);

        $period = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $logs = AttendanceLog::query()->whereBelongsTo($employee)
            ->whereDate('work_date', '>=', $period['from'])
            ->whereDate('work_date', '<=', $period['through'])->orderBy('work_date')->get();
        $settings = EdtrSetting::valuesFor('dtr-settings');

        return response()->view('hr::documents.dtr', [
            'employee' => $employee,
            'from' => Carbon::parse($period['from']),
            'through' => Carbon::parse($period['through']),
            'logs' => $logs,
            'clockFormat' => ($settings['time_format'] ?? '12') === '24' ? 'H:i' : 'g:i A',
            'showRemarks' => $settings['show_remarks'] ?? true,
        ])->header('Cache-Control', 'private, no-store');
    }
}
