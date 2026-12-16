<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class WarehouseRequestLine extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['inventory_item_id', 'quantity', 'unit', 'requested_item_name', 'specifications'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'reserved_quantity' => 'integer'];
    }

    public function displayName(): string
    {
        return $this->requested_item_name ?? $this->item?->name ?? '—';
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(WarehouseRequest::class, 'warehouse_request_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function movement(): HasOne
    {
        return $this->hasOne(StockMovement::class);
    }
}
