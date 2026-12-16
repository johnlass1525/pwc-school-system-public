<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Payroll\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class PurchaseDeliveryLine extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'procurement_delivery_lines';

    protected $fillable = ['purchase_order_line_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(PurchaseDelivery::class, 'purchase_delivery_id');
    }

    public function movement(): HasOne
    {
        return $this->hasOne(StockMovement::class);
    }
}
