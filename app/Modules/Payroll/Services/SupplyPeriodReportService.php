<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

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
        $end = match (true) {
            $report->isDateRange() => CarbonImmutable::parse($filters['through']),
            $report->isYearly() => $start->endOfYear(),
            $report->isQuarterly() => $start->endOfQuarter(),
            $report->isSemiannual() => $start->addMonths(5)->endOfMonth(),
            default => $start->endOfMonth(),
        };
        $dates = ['from' => $start->toDateString(), 'through' => $end->toDateString()];
        $rows = [];
        $totals = [];
        $columns = $report->hasMonthColumns() ? $report->monthColumns($filters) : [];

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
            $metrics = $this->labelOrderReceipts($source, $this->totals->calculate($source, $query));
            if ($columns !== []) {
                $months = array_map(fn (array $monthlyMetrics): array => $this->labelOrderReceipts($source, $monthlyMetrics),
                    $this->totals->byMonth($source, $query));
                array_push($rows, ...$this->monthColumnRows($activity, $metrics, $months, $columns, $report->periodTotalKey()));

                continue;
            }

            $count = array_shift($metrics);
            $rows[] = ['activity' => $activity, 'date_used' => $source->dateLabel(), 'records' => $count['value']];
            array_push($totals, ...$metrics);
        }

        return ['rows' => $rows, 'totals' => $totals];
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
     * @param  list<array{label: string, unit: ?string, value: int|string}>  $periodMetrics
     * @param  array<int|string, list<array{label: string, unit: ?string, value: int|string}>>  $months
     * @param  array<string, string>  $columns
     * @return list<array<string, int|string|null>>
     */
    private function monthColumnRows(string $activity, array $periodMetrics, array $months, array $columns, string $totalKey): array
    {
        $values = [];
        foreach ($months as $month => $metrics) {
            foreach ($metrics as $metric) {
                $values[$metric['label']][$metric['unit'] ?? ''][$month] = $metric['value'];
            }
        }

        $rows = [];
        foreach ($periodMetrics as $index => $metric) {
            $unit = $metric['unit'];
            $value = $metric['value'];
            $monthlyValues = $values[$metric['label']][$unit ?? ''] ?? [];
            $row = ['metric' => $index === 0 ? $activity : $metric['label'], 'unit' => $unit];
            foreach ($columns as $month => $name) {
                $row[Str::slug($name, '_')] = $monthlyValues[$month] ?? (is_string($value) ? '0.00' : 0);
            }
            $row[$totalKey] = $value;
            $rows[] = $row;
        }

        return $rows;
    }
}
