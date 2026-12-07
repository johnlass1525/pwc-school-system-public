<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiometricPunch extends Model
{
    protected $fillable = ['work_date', 'punched_at', 'direction', 'fingerprint_bypassed'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'punched_at' => 'datetime', 'fingerprint_bypassed' => 'boolean'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(BiometricEnrollment::class, 'biometric_enrollment_id');
    }

    public function directionLabel(): string
    {
        return $this->direction === 'in' ? 'Time In' : 'Time Out';
    }
}
