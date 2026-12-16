<?php

namespace App\Modules\Payroll\Enums;

use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use Illuminate\Validation\Rule;

enum SupplyReport: string
{
    case Assets = 'asset-register';
    case Stock = 'inventory-stock';
    case Movements = 'stock-movements';
    case WarehouseRequests = 'warehouse-requests';
    case Releases = 'warehouse-releases';
    case PurchaseRequests = 'purchase-requests';
    case Quotations = 'supplier-quotations';
    case Orders = 'purchase-orders';
    case Deliveries = 'deliveries';

    public const INVENTORY = 'Inventory Reports';

    public const WAREHOUSE = 'Warehouse Reports';

    public const PROCUREMENT = 'Procurement Reports';

    public function label(): string
    {
        return match ($this) {
            self::Assets => 'Asset Register Report',
            self::Stock => 'Stock Balance and Low Stock',
            self::Movements => 'Stock Movement History',
            self::WarehouseRequests => 'Department Request History',
            self::Releases => 'Warehouse Release History',
            self::PurchaseRequests => 'Purchase Request Status',
            self::Quotations => 'Supplier Quotation History',
            self::Orders => 'Purchase Order Summary',
            self::Deliveries => 'Delivery History',
        };
    }

    public function section(): string
    {
        return match ($this) {
            self::Assets, self::Stock, self::Movements => self::INVENTORY,
            self::WarehouseRequests, self::Releases => self::WAREHOUSE,
            default => self::PROCUREMENT,
        };
    }

    public function permissionKey(): string
    {
        $prefix = match ($this->section()) {
            self::INVENTORY => 'payroll.inventory',
            self::WAREHOUSE => 'warehouse',
            self::PROCUREMENT => 'procurement',
        };

        return $prefix.'.reports.'.$this->value;
    }

    public function ability(): string
    {
        return match ($this->section()) {
            self::INVENTORY => 'payroll.view',
            self::WAREHOUSE => 'warehouse.view',
            self::PROCUREMENT => 'procurement.view',
        };
    }

    public function currencyColumn(): ?string
    {
        return match ($this) {
            self::Assets => 'Cost',
            self::Quotations => 'Quoted total',
            self::Orders => 'Order total',
            default => null,
        };
    }

    public function dateColumn(): ?string
    {
        return match ($this) {
            self::Assets => 'acquired_on',
            self::Stock => null,
            self::Movements, self::Releases => 'moved_on',
            self::WarehouseRequests, self::PurchaseRequests => 'created_at',
            self::Quotations => 'quoted_on',
            self::Orders => 'ordered_on',
            self::Deliveries => 'delivered_on',
        };
    }

    public function dateLabel(): string
    {
        return match ($this) {
            self::Assets => 'Acquired',
            self::Movements => 'Movement date',
            self::Releases => 'Released',
            self::WarehouseRequests, self::PurchaseRequests => 'Requested',
            self::Quotations => 'Quoted',
            self::Orders => 'Ordered',
            self::Deliveries => 'Delivered',
            self::Stock => '',
        };
    }

    /** @return array<string, list<mixed>> */
    public function filterRules(): array
    {
        return [
            ...($this->dateColumn() === null ? [] : [
                'from' => ['nullable', 'date_format:Y-m-d'],
                'through' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            ]),
            ...match ($this) {
                self::Assets => ['department_id' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::enum(AssetStatus::class)]],
                self::Stock => ['stock' => ['nullable', Rule::in(['low', 'out', 'inactive'])]],
                self::Movements => ['inventory_item_id' => ['nullable', 'integer', 'min:1'], 'type' => ['nullable', Rule::enum(StockMovementType::class)]],
                self::WarehouseRequests, self::PurchaseRequests => [
                    'department_id' => ['nullable', 'integer', 'min:1'],
                    'status' => ['nullable', Rule::enum(WarehouseRequestStatus::class)],
                ],
                self::Releases => ['department_id' => ['nullable', 'integer', 'min:1'], 'inventory_item_id' => ['nullable', 'integer', 'min:1']],
                self::Quotations, self::Deliveries => ['supplier_id' => ['nullable', 'integer', 'min:1']],
                self::Orders => ['supplier_id' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::enum(PurchaseOrderStatus::class)]],
            },
        ];
    }
}
