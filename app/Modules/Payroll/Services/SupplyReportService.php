<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\AssetStatus;
use App\Modules\Payroll\Enums\StockMovementType;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\Asset;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\StockMovement;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Models\WarehouseRequestLine;
use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use App\Modules\Procurement\Models\ProcurementQuotation;
use App\Modules\Procurement\Models\PurchaseDelivery;
use App\Modules\Procurement\Models\PurchaseDeliveryLine;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\Supplier;
use Closure;
use DateTimeInterface;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

class SupplyReportService
{
    public function __construct(private WarehouseService $warehouse) {}

    /** @param array<string, mixed> $filters */
    public function query(SupplyReport $report, array $filters, User $actor): Builder
    {
        $query = match ($report) {
            SupplyReport::Assets => Asset::query()->with(['room', 'department', 'custodian']),
            SupplyReport::Stock => InventoryItem::query()->with('room'),
            SupplyReport::Movements => StockMovement::query()->with(['item', 'department', 'recorder']),
            SupplyReport::WarehouseRequests, SupplyReport::PurchaseRequests => WarehouseRequest::query()
                ->where('type', $report === SupplyReport::WarehouseRequests ? WarehouseRequestType::Department : WarehouseRequestType::Procurement)
                ->with(['department', 'requester', 'reviewer', 'replenishments', 'lines.item', 'purchaseOrder'])->withCount('quotations'),
            SupplyReport::Releases => StockMovement::query()->where('type', StockMovementType::Issue)
                ->whereNotNull('warehouse_request_line_id')->with(['item', 'department', 'recorder', 'warehouseRequestLine.request']),
            SupplyReport::Quotations => ProcurementQuotation::query()->with(['supplier', 'requisition']),
            SupplyReport::Orders => PurchaseOrder::query()->with(['requisition.department', 'lines']),
            SupplyReport::Deliveries => PurchaseDelivery::query()->with(['order', 'receiver', 'lines.orderLine']),
            default => throw new LogicException('Period summaries use the individual report queries.'),
        };

        if ($report->section() === SupplyReport::WAREHOUSE && ! WarehouseRequestType::Department->canManageQueue($actor)) {
            $query->where('department_id', $this->warehouse->departmentFor($actor) ?? 0);
        }

        $date = $report->dateColumn();
        if ($date !== null) {
            $query->when($filters['from'] ?? null, fn (Builder $rows, string $value): Builder => $rows->where($date, '>=', $value))
                ->when($filters['through'] ?? null, fn (Builder $rows, string $value): Builder => $rows->where($date, '<', Carbon::parse($value)->addDay()->toDateString()))
                ->orderByDesc($date);
        }

        foreach (['status', 'type', 'department_id', 'inventory_item_id', 'supplier_id'] as $field) {
            if (filled($filters[$field] ?? null)) {
                if ($report === SupplyReport::Deliveries && $field === 'supplier_id') {
                    $query->whereHas('order', fn (Builder $orders): Builder => $orders->where('supplier_id', $filters[$field]));
                } else {
                    $query->where($field, $filters[$field]);
                }
            }
        }

        match ($filters['stock'] ?? null) {
            'low' => $query->where('is_active', true)->whereColumn('on_hand', '<=', 'reorder_level'),
            'out' => $query->where('is_active', true)->whereColumn('on_hand', '<=', 'reserved'),
            'inactive' => $query->where('is_active', false),
            default => null,
        };

        if ($report === SupplyReport::Stock || $report === SupplyReport::Assets) {
            return $query->orderBy('name')->orderBy('id');
        }

        return $query->orderByDesc('id');
    }

    /** @return array<string, array{label: string, options: array<int|string, string>}> */
    public function optionFilters(SupplyReport $report, User $actor): array
    {
        $options = [];
        foreach (array_keys($report->filterRules()) as $field) {
            $filter = match ($field) {
                'department_id' => ['Department', Department::withTrashed()
                    ->when($report->section() === SupplyReport::WAREHOUSE && ! WarehouseRequestType::Department->canManageQueue($actor),
                        fn (Builder $query): Builder => $query->whereKey($this->warehouse->departmentFor($actor) ?? 0))
                    ->orderBy('name')->pluck('name', 'id')->all()],
                'inventory_item_id' => ['Item', InventoryItem::query()->orderBy('name')->get(['id', 'sku', 'name'])
                    ->mapWithKeys(fn (InventoryItem $item): array => [$item->id => $item->sku.' · '.$item->name])->all()],
                'supplier_id' => ['Supplier', Supplier::query()->orderBy('name')->pluck('name', 'id')->all()],
                'stock' => ['Stock status', ['low' => 'At or below reorder level', 'out' => 'No available stock', 'inactive' => 'Inactive items']],
                'type' => ['Movement type', $this->enumLabels(StockMovementType::cases())],
                'status' => ['Status', $this->enumLabels(match ($report) {
                    SupplyReport::Assets => AssetStatus::cases(),
                    SupplyReport::Orders => PurchaseOrderStatus::cases(),
                    default => WarehouseRequestStatus::cases(),
                })],
                default => null,
            };
            if ($filter !== null) {
                $options[$field] = ['label' => $filter[0], 'options' => $filter[1]];
            }
        }

        return $options;
    }

    /**
     * @template T
     *
     * @param  array<string, T>  $columns
     * @return list<array<string, T>>
     */
    public function dateRangeColumnGroups(array $columns): array
    {
        $rowLabels = array_slice($columns, 0, 2);
        $monthColumns = array_slice($columns, 2, -1);
        $totalColumn = array_slice($columns, -1);

        return array_map(fn (array $months): array => $rowLabels + $months + $totalColumn,
            array_chunk($monthColumns, 12, preserve_keys: true));
    }

    /** @param list<AssetStatus|PurchaseOrderStatus|StockMovementType|WarehouseRequestStatus> $cases */
    private function enumLabels(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn (HasLabel $case): array => [$case->value => $case->getLabel()])->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string|Closure>
     */
    public function fields(SupplyReport $report, array $filters = []): array
    {
        if ($report->hasMonthColumns()) {
            $months = $report->monthColumns($filters);

            return [
                'Metric' => 'metric', 'Unit' => 'unit',
                ...array_combine($months, array_map(fn (string $label): string => Str::slug($label, '_'), $months)),
                $report->periodTotalLabel() => $report->periodTotalKey(),
            ];
        }

        return match ($report) {
            SupplyReport::Assets => [
                'Asset tag' => 'asset_tag', 'Asset' => 'name', 'Category' => 'category', 'Serial number' => 'serial_number',
                'Department' => 'department.name', 'Room' => 'room.code', 'Custodian' => 'custodian.full_name',
                'Status' => 'status', 'Acquired' => 'acquired_on',
                'Cost' => 'acquisition_cost',
            ],
            SupplyReport::Stock => [
                'Item code' => 'sku', 'Item' => 'name', 'Category' => 'category', 'Room' => 'room.code', 'Unit' => 'unit',
                'On hand' => 'on_hand', 'Reserved' => 'reserved', 'Available' => fn (InventoryItem $item): int => $item->availableQuantity(),
                'Reorder level' => 'reorder_level',
                'Stock status' => fn (InventoryItem $item): string => match (true) {
                    ! $item->is_active => 'Inactive',
                    $item->availableQuantity() <= 0 => 'No available stock',
                    $item->on_hand <= $item->reorder_level => 'Low stock',
                    default => 'In stock',
                },
            ],
            SupplyReport::Movements, SupplyReport::Releases => [
                'Date' => 'moved_on', 'Item code' => 'item.sku', 'Item' => 'item.name',
                'Unit' => $report === SupplyReport::Releases ? 'warehouseRequestLine.unit' : 'item.unit',
                ...($report === SupplyReport::Releases
                    ? ['Request' => fn (StockMovement $movement): ?string => $movement->warehouseRequestLine?->request?->number()]
                    : ['Movement type' => 'type']),
                'Quantity' => 'quantity', 'Balance after' => 'balance_after', 'Department' => 'department.name',
                'Reference' => 'reference', 'Recorded by' => 'recorder.name',
            ],
            SupplyReport::WarehouseRequests, SupplyReport::PurchaseRequests => [
                'Request' => fn (WarehouseRequest $request): string => $request->number(),
                'Requested on' => 'created_at', 'Department' => fn (WarehouseRequest $request): string => $request->department?->name ?? 'Shared warehouse',
                'Requested by' => 'requester.name', 'Purpose' => 'purpose',
                'Items' => fn (WarehouseRequest $request): string => $request->lines->map(
                    fn (WarehouseRequestLine $line): string => "{$line->quantity} {$line->unit} · ".$line->displayName())->implode('; '),
                'Status' => fn (WarehouseRequest $request): string => $request->progressLabel(),
                'Reviewed by' => 'reviewer.name',
                ...($report === SupplyReport::PurchaseRequests
                    ? ['Quotes' => 'quotations_count', 'Order' => fn (WarehouseRequest $request): ?string => $request->purchaseOrder?->number()]
                    : ['Release reference' => 'completion_reference']),
            ],
            SupplyReport::Quotations => [
                'Quote reference' => 'reference', 'Quoted on' => 'quoted_on', 'Supplier' => 'supplier.name', 'Valid through' => 'valid_until',
                'Request' => fn (ProcurementQuotation $quote): ?string => $quote->requisition?->number(),
                'Selected' => fn (ProcurementQuotation $quote): string => (int) $quote->requisition?->selected_quotation_id === (int) $quote->getKey() ? 'Yes' : 'No',
                'Lead time (days)' => 'delivery_days', 'Quoted total' => 'total',
            ],
            SupplyReport::Orders => [
                'Order' => fn (PurchaseOrder $order): string => $order->number(), 'Ordered on' => 'ordered_on',
                'Expected on' => 'expected_on', 'Supplier' => 'supplier_name', 'Department' => 'requisition.department.name', 'Status' => 'status',
                'Received / ordered' => fn (PurchaseOrder $order): string => $order->lines->map(
                    fn (PurchaseOrderLine $line): string => "{$line->received_quantity}/{$line->quantity} {$line->unit} · {$line->item_name}")->implode('; '),
                'Order total' => 'total',
            ],
            SupplyReport::Deliveries => [
                'Received on' => 'delivered_on', 'Delivery reference' => 'reference', 'Order' => fn (PurchaseDelivery $delivery): ?string => $delivery->order?->number(),
                'Supplier' => 'order.supplier_name', 'Received by' => 'receiver.name',
                'Items received' => fn (PurchaseDelivery $delivery): string => $delivery->lines->map(
                    fn (PurchaseDeliveryLine $line): string => "{$line->quantity} {$line->orderLine?->unit} · {$line->orderLine?->item_name}")->implode('; '),
                'Notes' => 'notes',
            ],
            SupplyReport::InventoryMonthly, SupplyReport::WarehouseMonthly, SupplyReport::ProcurementMonthly => [
                'Activity' => 'activity', 'Date used' => 'date_used', 'Records' => 'records',
            ],

        };
    }

    /**
     * @param  array<string, string|Closure>  $fields
     * @return array<string, int|string|null>
     */
    public function row(Model|array $record, array $fields, ?string $currencyColumn = null): array
    {
        $row = [];
        foreach ($fields as $label => $field) {
            $value = $field instanceof Closure ? $field($record) : data_get($record, $field);
            $row[Str::slug($label, '_')] = match (true) {
                $value instanceof HasLabel => $value->getLabel(),
                $value instanceof DateTimeInterface => $value->format('M j, Y'),
                $label === $currencyColumn => $this->money($value),
                default => $value,
            };
        }

        return $row;
    }

    /**
     * @param  array<string, int|string|null>  $record
     * @param  array<string, string|Closure>  $fields
     * @return array<string, int|string|null>
     */
    public function summaryDisplayRow(SupplyReport $report, array $record, array $fields): array
    {
        $row = $this->row($record, $fields);
        if (! $report->hasMonthColumns()) {
            return $row;
        }

        $values = array_map(fn (int|string $value): string => is_int($value)
            ? number_format($value)
            : number_format((float) $value, 2), array_slice($row, 2, preserve_keys: true));

        return array_replace($row, $values);
    }

    private function money(?string $amount): ?string
    {
        return $amount === null ? null : '₱'.number_format((float) $amount, 2);
    }
}
