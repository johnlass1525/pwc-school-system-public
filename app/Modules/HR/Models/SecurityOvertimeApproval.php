<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class SecurityOvertimeApproval extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'security_overtime_approvals';

    protected $fillable = ['personnel_id', 'legacy_id', 'time_in_key', 'time_out_key', 'time_in', 'time_out', 'regular_minutes',
        'overtime_minutes', 'hourly_rate', 'amount', 'status', 'approved_by', 'legacy_approver', 'approved_at', 'remarks'];

    protected function casts(): array
    {
        return ['time_in' => 'datetime', 'time_out' => 'datetime', 'approved_at' => 'datetime',
            'regular_minutes' => 'integer', 'overtime_minutes' => 'integer', 'hourly_rate' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(SecurityMaintenancePerson::class, 'personnel_id')->withTrashed();
    }
}
