<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiometricPunch extends Model
{
    protected $fillable = ['work_date', 'punched_at', 'direction', 'fingerprint_bypassed', 'edtr_zone_id', 'zone_assignment_matched'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'punched_at' => 'datetime', 'fingerprint_bypassed' => 'boolean', 'zone_assignment_matched' => 'boolean'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(BiometricEnrollment::class, 'biometric_enrollment_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(EdtrZone::class, 'edtr_zone_id');
    }

    public function directionLabel(): string
    {
        return $this->direction === 'in' ? 'Time In' : 'Time Out';
    }
}
