<?php

namespace App\Modules\Procurement\Models;

use App\Models\User;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class PurchaseOrder extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'procurement_orders';

    protected $fillable = [
        'warehouse_request_id', 'supplier_id', 'supplier_name', 'supplier_address', 'ordered_by', 'ordered_on',
        'expected_on', 'procurement_quotation_id', 'quotation_reference', 'terms', 'status', 'total', 'cancelled_by', 'cancelled_at', 'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class, 'ordered_on' => 'date', 'expected_on' => 'date',
            'total' => 'decimal:2', 'cancelled_at' => 'datetime',
        ];
    }

    public function number(): string
    {
        return 'PO-'.$this->ordered_on->format('Y').'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(WarehouseRequest::class, 'warehouse_request_id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(ProcurementQuotation::class, 'procurement_quotation_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(PurchaseDelivery::class);
    }
}
