<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceDtr;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\SecurityDutyHoliday;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Models\SecurityOvertimeApproval;
use App\Modules\HR\Services\SecurityDutyService;
use App\Modules\HR\Services\SecurityMaintenanceDtrService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class SecurityMaintenanceDtrController
{
    public function __invoke(Request $request, SecurityMaintenanceDtrService $dtr, SecurityDutyService $duty): Response
    {
        abort_unless(SecurityMaintenanceDtr::canAccess(), 403);
        $report = $request->query('report', 'dtr');
        abort_unless(is_string($report) && ($report === 'dtr' || isset(SecurityMaintenanceDtr::REPORTS[$report])), 404);
        $fixedDesignation = SecurityMaintenanceDtr::cardDesignation($report);
        $isCard = $report === 'dtr' || $fixedDesignation !== null;
        $computation = in_array($report, ['computation', 'totals'], true);
        $usesDates = in_array($report, ['daily', 'range'], true);
        abort_unless(! $computation || SecurityMaintenanceDtr::canViewComputation(), 403);

        $filters = $request->validate([
            'designation' => [$computation || $fixedDesignation !== null ? 'nullable' : 'required', Rule::enum(SecurityMaintenanceType::class)],
            'personnel_id' => ['nullable', 'integer', 'min:1'],
            'orientation' => ['nullable', Rule::in(['portrait', 'landscape'])],
            'cards_per_page' => ['nullable', 'integer', Rule::in([2, 4])],
            ...($usesDates ? [
                'from' => ['required', 'date_format:Y-m-d'],
                'through' => [$report === 'range' ? 'required' : 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            ] : [
                'month' => ['required', 'date_format:Y-m'],
                'cutoff' => ['required', 'integer', Rule::in([1, 2])],
                'approved_by' => ['nullable', 'string', 'max:160'],
                'auto_print' => ['nullable', 'boolean'],
            ]),
        ]);

        $designation = $fixedDesignation ?? ($computation ? SecurityMaintenanceType::Guard : SecurityMaintenanceType::from($filters['designation']));
        $personnelId = isset($filters['personnel_id']) ? (int) $filters['personnel_id'] : null;
        if ($personnelId !== null) {
            abort_unless(SecurityMaintenancePerson::withTrashed()->where('designation', $designation)->whereKey($personnelId)->exists(), 404);
        }
        [$from, $through] = $this->period($report, $filters);
        $holidays = EdtrHoliday::query()->whereBetween('holiday_date', [$from->toDateString(), $through->toDateString()])
            ->get(['holiday_date', 'name'])->map(fn (EdtrHoliday $holiday): array => ['start' => $holiday->holiday_date, 'end' => $holiday->holiday_date, 'name' => $holiday->name])
            ->concat(SecurityDutyHoliday::query()->whereDate('starts_on', '<=', $through)->whereDate('ends_on', '>=', $from)->get()
                ->map(fn (SecurityDutyHoliday $holiday): array => ['start' => $holiday->starts_on, 'end' => $holiday->ends_on, 'name' => $holiday->name]))
            ->unique(fn (array $holiday): string => $holiday['start']->toDateString().'|'.$holiday['end']->toDateString().'|'.$holiday['name'])
            ->sortBy('start');

        $cards = collect($dtr->cards($designation, $personnelId, $from, $through));
        if (($usesDates || $isCard) && $personnelId === null) {
            $cards = $cards->filter(fn (array $card): bool => $card['sessions'] !== []);
        }
        if ($computation) {
            $cards = $cards->map(function (array $card) use ($duty, $from, $through): array {
                $rows = $duty->cutoff($card['person'], $from, $through);

                return [...$card, 'computed' => $rows, 'totals' => $duty->totals($rows)];
            });
        }

        $view = match (true) {
            $isCard => 'hr::documents.security-maintenance-dtr-cards',
            $computation => 'hr::documents.security-duty-computation',
            default => 'hr::documents.security-maintenance-dtr',
        };

        return response()->view($view, [
            'title' => $computation ? SecurityMaintenanceDtr::REPORTS[$report] : $designation->getLabel().($usesDates ? ' Attendance' : ' DTR'),
            'from' => $from,
            'through' => $through,
            'approvedBy' => $filters['approved_by'] ?? null,
            'holidays' => $holidays,
            'cards' => $cards,
            'attendance' => $usesDates,
            'totalsOnly' => $report === 'totals',
            'grandTotals' => $report === 'totals' ? $duty->combineTotals($cards->pluck('totals')) : [],
            'orientation' => $filters['orientation'] ?? ($computation ? 'landscape' : 'portrait'),
            'cardsPerPage' => (int) ($filters['cards_per_page'] ?? (($filters['orientation'] ?? null) === 'landscape' ? 2 : 4)),
            'designation' => $designation,
            'printFilters' => $isCard ? [
                'report' => $report,
                'designation' => $designation->value,
                'personnel_id' => $personnelId,
                'month' => $filters['month'],
                'cutoff' => $filters['cutoff'],
                'approved_by' => $filters['approved_by'] ?? null,
            ] : [],
            'autoPrint' => $isCard && $request->boolean('auto_print'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function approvedOvertime(Request $request): Response
    {
        abort_unless(SecurityMaintenanceDtr::canViewComputation(), 403);
        $filters = $request->validate([
            'personnel_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['required', 'date_format:Y-m-d'],
            'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = CarbonImmutable::parse($filters['from'])->startOfDay();
        $through = CarbonImmutable::parse($filters['through'])->endOfDay();
        $rows = SecurityOvertimeApproval::query()->with(['person', 'approver'])->where('status', 'approved')
            ->whereBetween('time_in', [$from, $through])
            ->when($filters['personnel_id'] ?? null, fn ($query, $id) => $query->where('personnel_id', $id))
            ->orderBy('time_in')->orderBy('id')->get();

        return response()->view('hr::documents.security-approved-overtime', compact('rows', 'from', 'through'))
            ->header('Cache-Control', 'private, no-store');
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function period(string $report, array $filters): array
    {
        if (in_array($report, ['daily', 'range'], true)) {
            $from = CarbonImmutable::parse($filters['from'])->startOfDay();
            $through = $report === 'daily' ? $from : CarbonImmutable::parse($filters['through']);

            return [$from, $through->endOfDay()];
        }
        $month = CarbonImmutable::parse($filters['month'].'-01')->startOfDay();
        $firstHalf = (int) $filters['cutoff'] === 1;

        return [$firstHalf ? $month : $month->day(16), ($firstHalf ? $month->day(15) : $month->endOfMonth())->endOfDay()];
    }
}
