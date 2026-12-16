<?php

namespace App\Modules\Procurement\Models;

use App\Modules\Payroll\Models\WarehouseRequestLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class ProcurementQuotationLine extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['warehouse_request_line_id', 'unit_cost', 'total', 'offer_details'];

    protected function casts(): array
    {
        return ['unit_cost' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function requisitionLine(): BelongsTo
    {
        return $this->belongsTo(WarehouseRequestLine::class, 'warehouse_request_line_id');
    }
}
