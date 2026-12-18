<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Enums\StockMovementType;
use App\Modules\Payroll\Enums\SupplyReport;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;

class SupplyReportTotals
{
    /** @return list<array{label: string, unit: ?string, value: int|string}> */
    public function calculate(SupplyReport $report, Builder $filtered): array
    {
        return $this->metrics($report, $filtered, null)[0] ?? [];
    }

    /** @return array<int|string, list<array{label: string, unit: ?string, value: int|string}>> */
    public function byMonth(SupplyReport $report, Builder $filtered): array
    {
        return $this->metrics($report, $filtered, 'SUBSTR(report.'.$report->dateColumn().', 1, 7)');
    }

    /** @return array<int|string, list<array{label: string, unit: ?string, value: int|string}>> */
    private function metrics(SupplyReport $report, Builder $filtered, ?string $month): array
    {
        $rows = $filtered->getQuery()->getConnection()->query()->fromSub(
            (clone $filtered)->reorder()->select($filtered->qualifyColumn('*'))->toBase(),
            'report',
        );
        $countLabel = match ($report) {
            SupplyReport::Assets => 'Assets',
            SupplyReport::Stock => 'Inventory items',
            SupplyReport::Movements => 'Stock movements',
            SupplyReport::WarehouseRequests, SupplyReport::PurchaseRequests => 'Requests',
            SupplyReport::Releases => 'Released item lines',
            SupplyReport::Quotations => 'Supplier quotations',
            SupplyReport::Orders => 'Purchase orders',
            SupplyReport::Deliveries => 'Deliveries',
            default => throw new LogicException('Summary totals come from individual reports.'),
        };
        $counts = $this->groupByMonth((clone $rows)->selectRaw('COUNT(*) as total'), $month)->get()
            ->map(fn (object $row): array => $this->row($row, $countLabel, (int) $row->total))->all();

        $metrics = [...$counts, ...match ($report) {
            SupplyReport::Assets => $this->money($rows, $month, 'Acquisition cost', 'report.acquisition_cost'),
            SupplyReport::Stock => $this->quantities($rows, $month, 'report.unit', [
                'On hand' => 'report.on_hand',
                'Reserved' => 'report.reserved',
                'Available' => 'report.on_hand - report.reserved',
            ]),
            SupplyReport::Movements => $this->stockMovements($rows, $month),
            SupplyReport::WarehouseRequests => $this->requestQuantities($rows, $month),
            SupplyReport::Releases => $this->quantities(
                $rows->join('warehouse_request_lines as line', 'line.id', '=', 'report.warehouse_request_line_id'),
                $month,
                'line.unit',
                ['Released' => 'report.quantity'],
            ),
            SupplyReport::PurchaseRequests => [
                ...$this->requestQuantities(clone $rows, $month),
                ...$this->money($rows->join('procurement_quotations as quote', 'quote.id', '=', 'report.selected_quotation_id'),
                    $month, 'Selected quotation value', 'quote.total'),
            ],
            SupplyReport::Quotations => [
                ...$this->quantities(
                    (clone $rows)->join('procurement_quotation_lines as offer', 'offer.procurement_quotation_id', '=', 'report.id')
                        ->join('warehouse_request_lines as line', 'line.id', '=', 'offer.warehouse_request_line_id'),
                    $month,
                    'line.unit',
                    ['Quantity across quoted offers' => 'line.quantity'],
                ),
                ...$this->money($rows, $month, 'Value of quoted offers', 'report.total'),
            ],
            SupplyReport::Orders => [
                ...$this->quantities(
                    (clone $rows)->join('procurement_order_lines as line', 'line.purchase_order_id', '=', 'report.id'),
                    $month,
                    'line.unit',
                    ['Ordered' => 'line.quantity', 'Received against orders' => 'line.received_quantity'],
                ),
                ...$this->money($rows, $month, 'Purchase order value', 'report.total'),
            ],
            SupplyReport::Deliveries => $this->deliveries($rows, $month),
        }];

        $grouped = [];
        foreach ($metrics as ['month' => $monthKey, 'label' => $label, 'unit' => $unit, 'value' => $value]) {
            $grouped[$monthKey][] = ['label' => $label, 'unit' => $unit, 'value' => $value];
        }

        return $grouped;
    }

    /** @return list<array{month: int|string, label: string, unit: ?string, value: int|string}> */
    private function stockMovements(QueryBuilder $rows, ?string $month): array
    {
        $rows->join('payroll_inventory_items as item', 'item.id', '=', 'report.inventory_item_id')
            ->select('report.type', 'item.unit')->selectRaw('SUM(report.quantity) as quantity')
            ->groupBy('report.type', 'item.unit')->orderBy('report.type')->orderBy('item.unit');

        return $this->groupByMonth($rows, $month)->get()
            ->map(fn (object $row): array => $this->row($row, StockMovementType::from($row->type)->getLabel(), (int) $row->quantity, $row->unit))
            ->all();
    }

    /** @return list<array{month: int|string, label: string, unit: ?string, value: int|string}> */
    private function requestQuantities(QueryBuilder $rows, ?string $month): array
    {
        return $this->quantities(
            $rows->join('warehouse_request_lines as line', 'line.warehouse_request_id', '=', 'report.id'),
            $month,
            'line.unit',
            ['Requested' => 'line.quantity'],
        );
    }

    /** @return list<array{month: int|string, label: string, unit: ?string, value: int|string}> */
    private function deliveries(QueryBuilder $rows, ?string $month): array
    {
        $lines = $rows->join('procurement_delivery_lines as receipt', 'receipt.purchase_delivery_id', '=', 'report.id')
            ->join('procurement_order_lines as line', 'line.id', '=', 'receipt.purchase_order_line_id');

        return [
            ...$this->quantities(clone $lines, $month, 'line.unit', ['Delivered' => 'receipt.quantity']),
            ...$this->money($lines, $month, 'Delivered value', 'receipt.quantity * line.unit_cost'),
        ];
    }

    /**
     * @param  array<string, string>  $amounts
     * @return list<array{month: int|string, label: string, unit: ?string, value: int|string}>
     */
    private function quantities(QueryBuilder $rows, ?string $month, string $unit, array $amounts): array
    {
        $rows->select("{$unit} as report_unit")->groupBy($unit)->orderBy($unit);
        foreach (array_values($amounts) as $index => $expression) {
            $rows->selectRaw("SUM({$expression}) as quantity_{$index}");
        }

        $totals = [];
        foreach ($this->groupByMonth($rows, $month)->get() as $row) {
            foreach (array_keys($amounts) as $index => $label) {
                $totals[] = $this->row($row, $label, (int) $row->{"quantity_{$index}"}, $row->report_unit);
            }
        }

        return $totals;
    }

    /** @return list<array{month: int|string, label: string, unit: ?string, value: int|string}> */
    private function money(QueryBuilder $rows, ?string $month, string $label, string $expression): array
    {
        return $this->groupByMonth($rows->selectRaw("COALESCE(SUM({$expression}), 0) as total"), $month)->get()
            ->map(fn (object $row): array => $this->row($row, $label,
                (string) BigDecimal::of((string) $row->total)->toScale(2, RoundingMode::HalfUp), 'PHP'))
            ->all();
    }

    private function groupByMonth(QueryBuilder $rows, ?string $month): QueryBuilder
    {
        return $month === null ? $rows->selectRaw('0 as report_month')
            : $rows->selectRaw("{$month} as report_month")->groupByRaw($month);
    }

    /** @return array{month: int|string, label: string, unit: ?string, value: int|string} */
    private function row(object $row, string $label, int|string $value, ?string $unit = null): array
    {
        return ['month' => $row->report_month, 'label' => $label, 'unit' => $unit, 'value' => $value];
    }
}
