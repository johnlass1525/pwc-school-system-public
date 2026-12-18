<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceDtr;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\SecurityMaintenanceDtrService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class SecurityMaintenanceDtrController
{
    public function __invoke(Request $request, SecurityMaintenanceDtrService $service): Response
    {
        abort_unless(SecurityMaintenanceDtr::canAccess(), 403);
        $filters = $request->validate([
            'designation' => ['required', Rule::enum(SecurityMaintenanceType::class)],
            'personnel_id' => ['nullable', 'integer', 'min:1'],
            'month' => ['required', 'date_format:Y-m'],
            'cutoff' => ['required', 'integer', Rule::in([1, 2])],
            'approved_by' => ['nullable', 'string', 'max:160'],
        ]);

        $designation = SecurityMaintenanceType::from($filters['designation']);
        $personnelId = isset($filters['personnel_id']) ? (int) $filters['personnel_id'] : null;
        if ($personnelId !== null) {
            abort_unless(SecurityMaintenancePerson::withTrashed()->where('designation', $designation->value)->whereKey($personnelId)->exists(), 404);
        }

        $month = CarbonImmutable::parse($filters['month'].'-01')->startOfDay();
        $firstHalf = (int) $filters['cutoff'] === 1;
        $from = $firstHalf ? $month : $month->day(16);
        $through = ($firstHalf ? $month->day(15) : $month->endOfMonth())->endOfDay();

        return response()->view('hr::documents.security-maintenance-dtr', [
            'title' => $designation->getLabel().' DTR',
            'from' => $from,
            'through' => $through,
            'approvedBy' => $filters['approved_by'] ?? null,
            'holidays' => EdtrHoliday::query()->whereBetween('holiday_date', [$from->toDateString(), $through->toDateString()])
                ->orderBy('holiday_date')->get(['holiday_date', 'name']),
            'cards' => $service->cards($designation, $personnelId, $from, $through),
        ])->header('Cache-Control', 'private, no-store');
    }
}
