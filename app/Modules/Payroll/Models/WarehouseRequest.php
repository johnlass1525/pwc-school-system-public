<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Procurement\Models\ProcurementQuotation;
use App\Modules\Procurement\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class WarehouseRequest extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = [
        'type', 'status', 'department_id', 'department_request_id', 'requested_by', 'purpose', 'reviewed_by', 'reviewed_at', 'review_notes',
        'completed_by', 'completed_at', 'completion_reference', 'cancelled_by', 'cancelled_at',
        'selected_quotation_id', 'quotation_selected_by', 'quotation_selected_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => WarehouseRequestType::class, 'status' => WarehouseRequestStatus::class,
            'reviewed_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime',
            'quotation_selected_at' => 'datetime',
        ];
    }

    public function number(): string
    {
        return ($this->type === WarehouseRequestType::Procurement ? 'PR-' : 'WR-').$this->getKey();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(WarehouseRequestLine::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(ProcurementQuotation::class);
    }

    public function selectedQuotation(): BelongsTo
    {
        return $this->belongsTo(ProcurementQuotation::class);
    }

    public function quotationSelector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'quotation_selected_by');
    }

    public function purchaseOrder(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function departmentRequest(): BelongsTo
    {
        return $this->belongsTo(self::class, 'department_request_id');
    }

    public function replenishments(): HasMany
    {
        return $this->hasMany(self::class, 'department_request_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
