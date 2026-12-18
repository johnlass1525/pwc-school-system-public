<?php

namespace App\Modules\Payroll\Enums;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use Carbon\CarbonImmutable;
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
    case InventoryMonthly = 'inventory-monthly';
    case WarehouseMonthly = 'warehouse-monthly';
    case ProcurementMonthly = 'procurement-monthly';
    case InventoryQuarterly = 'inventory-quarterly';
    case WarehouseQuarterly = 'warehouse-quarterly';
    case ProcurementQuarterly = 'procurement-quarterly';
    case InventorySemiannual = 'inventory-semiannual';
    case WarehouseSemiannual = 'warehouse-semiannual';
    case ProcurementSemiannual = 'procurement-semiannual';
    case InventoryYearly = 'inventory-yearly';
    case WarehouseYearly = 'warehouse-yearly';
    case ProcurementYearly = 'procurement-yearly';
    case InventoryDateRange = 'inventory-date-range';
    case WarehouseDateRange = 'warehouse-date-range';
    case ProcurementDateRange = 'procurement-date-range';

    public const INVENTORY = 'Inventory Reports';

    public const WAREHOUSE = 'Warehouse Reports';

    public const PROCUREMENT = 'Procurement Reports';

    public const MONTHS = [
        1 => 'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];

    public const QUARTERS = [
        1 => 'Q1 (January–March)',
        2 => 'Q2 (April–June)',
        3 => 'Q3 (July–September)',
        4 => 'Q4 (October–December)',
    ];

    public const HALVES = [
        1 => 'First Half (January–June)',
        2 => 'Second Half (July–December)',
    ];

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
            self::InventoryMonthly => 'Inventory Monthly Summary',
            self::WarehouseMonthly => 'Warehouse Monthly Summary',
            self::ProcurementMonthly => 'Procurement Monthly Summary',
            self::InventoryQuarterly => 'Inventory Quarterly Summary',
            self::WarehouseQuarterly => 'Warehouse Quarterly Summary',
            self::ProcurementQuarterly => 'Procurement Quarterly Summary',
            self::InventorySemiannual => 'Inventory Semiannual Summary',
            self::WarehouseSemiannual => 'Warehouse Semiannual Summary',
            self::ProcurementSemiannual => 'Procurement Semiannual Summary',
            self::InventoryYearly => 'Inventory Yearly Summary',
            self::WarehouseYearly => 'Warehouse Yearly Summary',
            self::ProcurementYearly => 'Procurement Yearly Summary',
            self::InventoryDateRange => 'Inventory Custom Date Range Summary',
            self::WarehouseDateRange => 'Warehouse Custom Date Range Summary',
            self::ProcurementDateRange => 'Procurement Custom Date Range Summary',
        };
    }

    public function section(): string
    {
        return match ($this) {
            self::Assets, self::Stock, self::Movements,
            self::InventoryMonthly, self::InventoryQuarterly, self::InventorySemiannual, self::InventoryYearly, self::InventoryDateRange => self::INVENTORY,
            self::WarehouseRequests, self::Releases,
            self::WarehouseMonthly, self::WarehouseQuarterly, self::WarehouseSemiannual, self::WarehouseYearly, self::WarehouseDateRange => self::WAREHOUSE,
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

    /** @return list<self> */
    public function summarySources(): array
    {
        return match ($this) {
            self::InventoryMonthly, self::InventoryQuarterly, self::InventorySemiannual, self::InventoryYearly, self::InventoryDateRange => [self::Assets, self::Movements],
            self::WarehouseMonthly, self::WarehouseQuarterly, self::WarehouseSemiannual, self::WarehouseYearly, self::WarehouseDateRange => [self::WarehouseRequests, self::Releases],
            self::ProcurementMonthly, self::ProcurementQuarterly, self::ProcurementSemiannual, self::ProcurementYearly, self::ProcurementDateRange => [
                self::PurchaseRequests, self::Quotations, self::Orders, self::Deliveries,
            ],
            default => [],
        };
    }

    public function isMonthly(): bool
    {
        return in_array($this, [self::InventoryMonthly, self::WarehouseMonthly, self::ProcurementMonthly], true);
    }

    public function isQuarterly(): bool
    {
        return in_array($this, [self::InventoryQuarterly, self::WarehouseQuarterly, self::ProcurementQuarterly], true);
    }

    public function isSemiannual(): bool
    {
        return in_array($this, [self::InventorySemiannual, self::WarehouseSemiannual, self::ProcurementSemiannual], true);
    }

    public function isYearly(): bool
    {
        return in_array($this, [self::InventoryYearly, self::WarehouseYearly, self::ProcurementYearly], true);
    }

    public function isDateRange(): bool
    {
        return in_array($this, [self::InventoryDateRange, self::WarehouseDateRange, self::ProcurementDateRange], true);
    }

    public function hasMonthColumns(): bool
    {
        return $this->isQuarterly() || $this->isSemiannual() || $this->isYearly() || $this->isDateRange();
    }

    public function isSummary(): bool
    {
        return $this->summarySources() !== [];
    }

    public function canAccess(User $actor): bool
    {
        if ($actor->is_active === false) {
            return false;
        }

        if ($this->isSummary()) {
            return array_any($this->summarySources(), fn (self $source): bool => $source->canAccess($actor));
        }

        return PageAccess::allowsPage($this->permissionKey(), $actor)
            && ($actor->can($this->ability())
                || (in_array($this, [self::Stock, self::Movements], true) && $actor->can('warehouse.manage')));
    }

    /** @return array<string, int|string> */
    public function defaultFilters(): array
    {
        $today = today();

        return match (true) {
            $this->isMonthly() => ['month' => $today->month, 'year' => $today->year],
            $this->isQuarterly() => ['quarter' => $today->quarter, 'year' => $today->year],
            $this->isSemiannual() => ['half' => $today->month <= 6 ? 1 : 2, 'year' => $today->year],
            $this->isYearly() => ['year' => $today->year],
            $this->isDateRange() => ['from' => $today->copy()->startOfMonth()->toDateString(), 'through' => $today->toDateString()],
            default => [],
        };
    }

    /** @param array<string, mixed> $filters */
    public function periodStart(array $filters): CarbonImmutable
    {
        if ($this->isDateRange()) {
            return CarbonImmutable::parse($filters['from']);
        }

        $month = match (true) {
            $this->isMonthly() => (int) $filters['month'],
            $this->isQuarterly() => ((int) $filters['quarter'] - 1) * 3 + 1,
            $this->isSemiannual() => ((int) $filters['half'] - 1) * 6 + 1,
            default => 1,
        };

        return today()->toImmutable()->setDate((int) $filters['year'], $month, 1);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    public function monthColumns(array $filters): array
    {
        $filters += $this->defaultFilters();
        $start = $this->periodStart($filters)->startOfMonth();
        $end = match (true) {
            $this->isDateRange() => CarbonImmutable::parse($filters['through'])->startOfMonth(),
            $this->isQuarterly() => $start->addMonths(2),
            $this->isSemiannual() => $start->addMonths(5),
            default => $start->addMonths(11),
        };
        $format = $this->isDateRange() ? 'M Y' : 'F';

        $columns = [];
        for ($month = $start; $month <= $end; $month = $month->addMonth()) {
            $columns[$month->format('Y-m')] = $month->format($format);
        }

        return $columns;
    }

    public function periodTotalLabel(): string
    {
        return match (true) {
            $this->isQuarterly() => 'Quarterly Total',
            $this->isSemiannual() => 'Half-Year Total',
            $this->isDateRange() => 'Range Total',
            default => 'Yearly Total',
        };
    }

    public function periodTotalKey(): string
    {
        return match (true) {
            $this->isQuarterly() => 'quarterly_total',
            $this->isSemiannual() => 'half_year_total',
            $this->isDateRange() => 'range_total',
            default => 'yearly_total',
        };
    }

    /** @param array<string, mixed> $filters */
    public function periodLabel(array $filters): string
    {
        if ($this->isQuarterly()) {
            return 'Q'.$filters['quarter'].' '.$this->periodStart($filters)->format('Y');
        }

        if ($this->isSemiannual()) {
            return self::HALVES[$filters['half']].' '.$this->periodStart($filters)->format('Y');
        }

        if ($this->isDateRange()) {
            return $this->periodStart($filters)->format('M j, Y').' – '.CarbonImmutable::parse($filters['through'])->format('M j, Y');
        }

        return $this->periodStart($filters)->format($this->isMonthly() ? 'F Y' : 'Y');
    }

    /** @param array<string, mixed> $filters */
    public function downloadPeriod(array $filters): string
    {
        return match (true) {
            $this->isQuarterly() => $this->periodStart($filters)->format('Y').'-Q'.$filters['quarter'],
            $this->isSemiannual() => $this->periodStart($filters)->format('Y').'-H'.$filters['half'],
            $this->isDateRange() => $filters['from'].'-to-'.$filters['through'],
            $this->isSummary() => $this->periodStart($filters)->format($this->isMonthly() ? 'Y-m' : 'Y'),
            default => today()->toDateString(),
        };
    }

    /** @param array<string, mixed> $filters */
    public function totalsTitle(array $filters): string
    {
        return match (true) {
            $this->isYearly() => 'Yearly totals for '.$this->periodLabel($filters),
            $this->isMonthly() => 'Totals for '.$this->periodLabel($filters),
            default => 'Totals for filtered results',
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
            default => null,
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
            default => '',
        };
    }

    /** @return array<string, list<mixed>> */
    public function filterRules(): array
    {
        if ($this->isDateRange()) {
            return [
                'from' => ['required', 'date_format:Y-m-d'],
                'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ];
        }

        if ($this->isSummary()) {
            return [
                ...($this->isMonthly() ? ['month' => ['required', 'integer', 'between:1,12']] : []),
                ...($this->isQuarterly() ? ['quarter' => ['required', 'integer', 'between:1,4']] : []),
                ...($this->isSemiannual() ? ['half' => ['required', 'integer', 'between:1,2']] : []),
                'year' => ['required', 'integer', 'between:1,9998'],
            ];
        }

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
                default => [],
            },
        ];
    }
}
