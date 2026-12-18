<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class SecurityDutySchedule extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'security_duty_schedules';

    protected $fillable = ['personnel_id', 'legacy_key', 'name', 'starts_at', 'ends_at', 'effective_from', 'effective_through',
        'early_minutes', 'graveyard', 'is_active', 'monthly_rate', 'daily_rate', 'hourly_rate'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_through' => 'date', 'early_minutes' => 'integer',
            'graveyard' => 'boolean', 'is_active' => 'boolean', 'monthly_rate' => 'decimal:2',
            'daily_rate' => 'decimal:2', 'hourly_rate' => 'decimal:2'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(SecurityMaintenancePerson::class, 'personnel_id')->withTrashed();
    }
}
