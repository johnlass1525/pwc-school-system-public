<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\StockMovementType;
use App\Modules\Procurement\Models\PurchaseDeliveryLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class StockMovement extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'payroll_stock_movements';

    protected $fillable = [
        'type', 'moved_on', 'quantity', 'balance_after', 'department_id', 'recorded_by', 'reference', 'notes', 'warehouse_request_line_id',
        'purchase_delivery_line_id',
    ];

    protected function casts(): array
    {
        return ['type' => StockMovementType::class, 'moved_on' => 'date', 'quantity' => 'integer', 'balance_after' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function purchaseDeliveryLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseDeliveryLine::class);
    }

    public function warehouseRequestLine(): BelongsTo
    {
        return $this->belongsTo(WarehouseRequestLine::class);
    }
}
