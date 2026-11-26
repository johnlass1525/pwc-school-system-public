<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Overrides a leave type's annual credits for one employee and year. */
class LeaveCredit extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['employee_id', 'leave_type_id', 'year', 'credits', 'remarks'];

    protected function casts(): array
    {
        return ['credits' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
