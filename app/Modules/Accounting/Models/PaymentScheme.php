<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Policies\FeesPolicy;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Cash or installment plan. installments: [{label, due_on, percent}], percents total 100. */
#[UsePolicy(FeesPolicy::class)]
class PaymentScheme extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['school_year_id', 'name', 'tuition_discount_percent', 'downpayment', 'installments', 'is_active'];

    protected function casts(): array
    {
        return [
            'tuition_discount_percent' => 'decimal:2',
            'downpayment' => 'decimal:2',
            'installments' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }
}
