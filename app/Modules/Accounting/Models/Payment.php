<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Policies\PaymentPolicy;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * An official receipt. Cancelled with a reason; encoding errors are corrected only on Payment modification
 * (each change with a reason, in payment_modifications, and audited).
 */
#[UsePolicy(PaymentPolicy::class)]
class Payment extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = [
        'or_no', 'student_id', 'paid_on', 'method', 'check_no', 'bank', 'check_date', 'reference_no', 'payer', 'total',
        'remarks', 'schedule', 'received_by', 'status', 'cancel_reason', 'cancelled_by', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
            'check_date' => 'date',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'total' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PaymentLine::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeValid(Builder $query): void
    {
        $query->where('status', PaymentStatus::Valid);
    }

    public function isCancelled(): bool
    {
        return $this->status === PaymentStatus::Cancelled;
    }
}
