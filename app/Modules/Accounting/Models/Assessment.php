<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Registrar\Models\Enrollment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** The fees charged on one enrollment (school year / term). */
class Assessment extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = [
        'enrollment_id', 'payment_scheme_id', 'optional_fee_ids', 'tuition_units', 'gross', 'tuition_total', 'discount', 'net', 'assessed_by', 'assessed_at',
    ];

    protected function casts(): array
    {
        return [
            'optional_fee_ids' => 'array',
            'tuition_units' => 'decimal:1',
            'gross' => 'decimal:2',
            'tuition_total' => 'decimal:2',
            'discount' => 'decimal:2',
            'net' => 'decimal:2',
            'assessed_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(PaymentScheme::class, 'payment_scheme_id')->withTrashed();
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AssessmentLine::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(AssessmentInstallment::class)->orderBy('sequence');
    }
}
