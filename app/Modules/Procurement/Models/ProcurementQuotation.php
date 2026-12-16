<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Payroll\Models\WarehouseRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class ProcurementQuotation extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['supplier_id', 'entered_by', 'reference', 'quoted_on', 'valid_until', 'delivery_days', 'terms', 'total', 'attachment_path'];

    protected function casts(): array
    {
        return ['quoted_on' => 'date', 'valid_until' => 'date', 'delivery_days' => 'integer', 'total' => 'decimal:2'];
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(WarehouseRequest::class, 'warehouse_request_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ProcurementQuotationLine::class);
    }

    public function isCurrent(): bool
    {
        return $this->supplier->is_active && ($this->valid_until === null || $this->valid_until->gte(today()));
    }
}
