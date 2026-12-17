<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use Carbon\CarbonImmutable;

class SupplyPeriodReportService
{
    public function __construct(private SupplyReportService $reports, private SupplyReportTotals $totals) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: list<array<string, int|string|null>>,
     *     totals: list<array{label: string, unit: ?string, value: int|string}>
     * }
     */
    public function summary(SupplyReport $report, array $filters, User $actor): array
    {
        $start = $report->periodStart($filters);
        $yearly = $report->isYearly();
        $end = $yearly ? $start->endOfYear() : $start->endOfMonth();
        $dates = ['from' => $start->toDateString(), 'through' => $end->toDateString()];
        $rows = [];
        $totals = [];
        $months = array_fill(1, 12, []);

        foreach ($report->summarySources() as $source) {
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
            $query = $this->reports->query($source, $dates, $actor);
            $metrics = $this->totals->calculate($source, $query);
            $count = array_shift($metrics);
            if ($yearly) {
                $totals[] = ['label' => $activity, 'unit' => null, 'value' => $count['value']];
                foreach ($this->totals->byMonth($source, $query) as $month => $monthMetrics) {
                    $monthMetrics[0]['label'] = $activity;
                    array_push($months[$month], ...$this->labelOrderReceipts($source, $monthMetrics));
                }
            } else {
                $rows[] = ['activity' => $activity, 'date_used' => $source->dateLabel(), 'records' => $count['value']];
            }
            array_push($totals, ...$this->labelOrderReceipts($source, $metrics));
        }

        return ['rows' => $yearly ? $this->monthRows($start, $months) : $rows, 'totals' => $totals];
    }

    /**
     * @param  list<array{label: string, unit: ?string, value: int|string}>  $metrics
     * @return list<array{label: string, unit: ?string, value: int|string}>
     */
    private function labelOrderReceipts(SupplyReport $source, array $metrics): array
    {
        if ($source !== SupplyReport::Orders) {
            return $metrics;
        }

        return array_map(function (array $metric): array {
            if ($metric['label'] === 'Received against orders') {
                $metric['label'] = 'Received to date for these orders';
            }

            return $metric;
        }, $metrics);
    }

    /**
     * @param  array<int, list<array{label: string, unit: ?string, value: int|string}>>  $months
     * @return list<array{month: string, metric: string, unit: ?string, quantity: ?int, amount: ?string}>
     */
    private function monthRows(CarbonImmutable $start, array $months): array
    {
        $rows = [];
        foreach ($months as $month => $metrics) {
            $monthName = $start->addMonths($month - 1)->format('F');
            foreach ($metrics ?: [['label' => 'No activity', 'unit' => null, 'value' => 0]] as $metric) {
                $value = $metric['value'];
                $rows[] = [
                    'month' => $monthName,
                    'metric' => $metric['label'],
                    'unit' => $metric['unit'],
                    'quantity' => is_int($value) ? $value : null,
                    'amount' => is_string($value) ? $value : null,
                ];
            }
        }

        return $rows;
    }
}
