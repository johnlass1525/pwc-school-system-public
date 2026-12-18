<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class SecurityPunchAdjustment extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'security_punch_adjustments';

    protected $fillable = ['personnel_id', 'source', 'source_id', 'punched_at', 'direction', 'reason', 'is_void', 'updated_by'];

    protected function casts(): array
    {
        return ['punched_at' => 'datetime', 'is_void' => 'boolean'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(SecurityMaintenancePerson::class, 'personnel_id')->withTrashed();
    }
}
