<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Payroll\Models\WarehouseRequestLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class PurchaseOrderLine extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'procurement_order_lines';

    protected $fillable = ['warehouse_request_line_id', 'item_name', 'item_code', 'unit', 'quantity', 'unit_cost', 'total', 'received_quantity'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer', 'received_quantity' => 'integer',
            'unit_cost' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    public function remainingQuantity(): int
    {
        return $this->quantity - $this->received_quantity;
    }

    public function requisitionLine(): BelongsTo
    {
        return $this->belongsTo(WarehouseRequestLine::class, 'warehouse_request_line_id');
    }
}
