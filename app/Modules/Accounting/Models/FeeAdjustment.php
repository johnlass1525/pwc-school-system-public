<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\DiscountBasis;
use App\Modules\Accounting\Policies\FeeAdjustmentPolicy;
use App\Modules\Registrar\Models\Enrollment;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Discount, scholarship, added charge or refund on a term account. */
#[UsePolicy(FeeAdjustmentPolicy::class)]
class FeeAdjustment extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['enrollment_id', 'educational_assistance_id', 'basis', 'type', 'description', 'amount', 'percent', 'reason', 'adjusted_on', 'adjusted_by'];

    protected function casts(): array
    {
        return ['type' => AdjustmentType::class, 'amount' => 'decimal:2', 'percent' => 'decimal:4', 'adjusted_on' => 'date', 'basis' => DiscountBasis::class];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function assistance(): BelongsTo
    {
        return $this->belongsTo(EducationalAssistance::class, 'educational_assistance_id')->withTrashed();
    }

    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    /** Effect on the balance (credits are negative). */
    public function signedAmount(): float
    {
        return $this->type->sign() * (float) $this->amount;
    }
}
