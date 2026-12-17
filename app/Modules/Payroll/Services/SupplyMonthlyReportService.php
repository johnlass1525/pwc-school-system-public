<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;

class SupplyMonthlyReportService
{
    public function __construct(private SupplyReportService $reports, private SupplyReportTotals $totals) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: list<array{activity: string, date_used: string, records: int}>,
     *     totals: list<array{label: string, unit: ?string, value: int|string}>
     * }
     */
    public function summary(SupplyReport $report, array $filters, User $actor): array
    {
        $month = $report->monthStart($filters);
        $dates = ['from' => $month->toDateString(), 'through' => $month->endOfMonth()->toDateString()];
        $rows = [];
        $totals = [];

        foreach ($report->monthlySources() as $source) {
            if (! $source->canAccess($actor)) {
                continue;
            }

            $activity = match ($source) {
                SupplyReport::Assets => 'Asset acquisitions',
                SupplyReport::Movements => 'Stock movements',
                SupplyReport::WarehouseRequests => 'Department requests',
                SupplyReport::Releases => 'Warehouse release lines',
                SupplyReport::PurchaseRequests => 'Purchase requests',
                SupplyReport::Quotations => 'Supplier quotations',
                SupplyReport::Orders => 'Purchase orders',
                SupplyReport::Deliveries => 'Deliveries',
            };
            $metrics = $this->totals->calculate($source, $this->reports->query($source, $dates, $actor));
            $count = array_shift($metrics);
            $rows[] = ['activity' => $activity, 'date_used' => $source->dateLabel(), 'records' => (int) $count['value']];

            if ($source === SupplyReport::Orders) {
                foreach ($metrics as &$metric) {
                    if ($metric['label'] === 'Received against orders') {
                        $metric['label'] = 'Received to date for these orders';
                    }
                }
                unset($metric);
            }
            array_push($totals, ...$metrics);
        }

        return ['rows' => $rows, 'totals' => $totals];
    }
}
