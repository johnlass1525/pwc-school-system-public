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
            default => throw new LogicException('Monthly summary totals come from individual reports.'),
        };
        $count = $this->row($countLabel, (clone $rows)->count());

        return [$count, ...match ($report) {
            SupplyReport::Assets => [$this->money('Acquisition cost', $rows->sum('report.acquisition_cost'))],
            SupplyReport::Stock => $this->quantities($rows, 'report.unit', [
                'On hand' => 'report.on_hand',
                'Reserved' => 'report.reserved',
                'Available' => 'report.on_hand - report.reserved',
            ]),
            SupplyReport::Movements => $this->stockMovements($rows),
            SupplyReport::WarehouseRequests => $this->requestQuantities($rows),
            SupplyReport::Releases => $this->quantities(
                $rows->join('warehouse_request_lines as line', 'line.id', '=', 'report.warehouse_request_line_id'),
                'line.unit',
                ['Released' => 'report.quantity'],
            ),
            SupplyReport::PurchaseRequests => [
                ...$this->requestQuantities(clone $rows),
                $this->money('Selected quotation value', $rows->join('procurement_quotations as quote', 'quote.id', '=', 'report.selected_quotation_id')->sum('quote.total')),
            ],
            SupplyReport::Quotations => [
                ...$this->quantities(
                    (clone $rows)->join('procurement_quotation_lines as offer', 'offer.procurement_quotation_id', '=', 'report.id')
                        ->join('warehouse_request_lines as line', 'line.id', '=', 'offer.warehouse_request_line_id'),
                    'line.unit',
                    ['Quantity across quoted offers' => 'line.quantity'],
                ),
                $this->money('Value of quoted offers', $rows->sum('report.total')),
            ],
            SupplyReport::Orders => [
                ...$this->quantities(
                    (clone $rows)->join('procurement_order_lines as line', 'line.purchase_order_id', '=', 'report.id'),
                    'line.unit',
                    ['Ordered' => 'line.quantity', 'Received against orders' => 'line.received_quantity'],
                ),
                $this->money('Purchase order value', $rows->sum('report.total')),
            ],
            SupplyReport::Deliveries => $this->deliveries($rows),
            default => throw new LogicException('Monthly summary totals come from individual reports.'),
        }];
    }

    /** @return list<array{label: string, unit: ?string, value: int|string}> */
    private function stockMovements(QueryBuilder $rows): array
    {
        return $rows->join('payroll_inventory_items as item', 'item.id', '=', 'report.inventory_item_id')
            ->select('report.type', 'item.unit')->selectRaw('SUM(report.quantity) as quantity')
            ->groupBy('report.type', 'item.unit')->orderBy('report.type')->orderBy('item.unit')->get()
            ->map(fn (object $row): array => $this->row(StockMovementType::from($row->type)->getLabel(), (int) $row->quantity, $row->unit))
            ->all();
    }

    /** @return list<array{label: string, unit: ?string, value: int|string}> */
    private function requestQuantities(QueryBuilder $rows): array
    {
        return $this->quantities(
            $rows->join('warehouse_request_lines as line', 'line.warehouse_request_id', '=', 'report.id'),
            'line.unit',
            ['Requested' => 'line.quantity'],
        );
    }

    /** @return list<array{label: string, unit: ?string, value: int|string}> */
    private function deliveries(QueryBuilder $rows): array
    {
        $lines = $rows->join('procurement_delivery_lines as receipt', 'receipt.purchase_delivery_id', '=', 'report.id')
            ->join('procurement_order_lines as line', 'line.id', '=', 'receipt.purchase_order_line_id');
        $value = (clone $lines)->selectRaw('SUM(receipt.quantity * line.unit_cost) as delivered_value')->first()->delivered_value;

        return [
            ...$this->quantities($lines, 'line.unit', ['Delivered' => 'receipt.quantity']),
            $this->money('Delivered value', $value ?? 0),
        ];
    }

    /**
     * @param  array<string, string>  $amounts
     * @return list<array{label: string, unit: ?string, value: int|string}>
     */
    private function quantities(QueryBuilder $rows, string $unit, array $amounts): array
    {
        $rows->select("{$unit} as report_unit");
        foreach (array_values($amounts) as $index => $expression) {
            $rows->selectRaw("SUM({$expression}) as quantity_{$index}");
        }

        $totals = [];
        foreach ($rows->groupBy($unit)->orderBy($unit)->get() as $row) {
            foreach (array_keys($amounts) as $index => $label) {
                $totals[] = $this->row($label, (int) $row->{"quantity_{$index}"}, $row->report_unit);
            }
        }

        return $totals;
    }

    /** @return array{label: string, unit: ?string, value: int|string} */
    private function money(string $label, int|float|string $value): array
    {
        return $this->row($label, (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp), 'PHP');
    }

    /** @return array{label: string, unit: ?string, value: int|string} */
    private function row(string $label, int|string $value, ?string $unit = null): array
    {
        return ['label' => $label, 'unit' => $unit, 'value' => $value];
    }
}
