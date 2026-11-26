<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * One grading-period grade. Every change is audited (old value, new value, reason, user).
 * Write grades through GradingService, never directly.
 */
class Grade extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['enrollment_subject_id', 'period', 'grade', 'encoded_by', 'change_reason'];

    protected function casts(): array
    {
        return ['grade' => 'decimal:2'];
    }

    public function enrollmentSubject(): BelongsTo
    {
        return $this->belongsTo(EnrollmentSubject::class);
    }

    public function encoder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by');
    }
}
