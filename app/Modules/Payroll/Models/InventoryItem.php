<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Registrar\Models\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class InventoryItem extends Model implements AuditableContract
{
    use Auditable;

    public const MAX_QUANTITY = 2_147_483_647;

    protected $table = 'payroll_inventory_items';

    protected $fillable = ['sku', 'name', 'category', 'unit', 'reorder_level', 'room_id', 'is_active'];

    protected function casts(): array
    {
        return ['on_hand' => 'integer', 'reserved' => 'integer', 'reorder_level' => 'integer', 'is_active' => 'boolean'];
    }

    public function availableQuantity(): int
    {
        return $this->on_hand - $this->reserved;
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
