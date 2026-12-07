<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Policies\LeaveRequestPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(LeaveRequestPolicy::class)]
class LeaveRequest extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'employee_id', 'leave_type_id', 'starts_on', 'ends_on', 'half_day', 'days', 'reason', 'status',
        'filed_by', 'reviewed_by', 'reviewed_at', 'review_remarks', 'leave_address', 'leave_phone', 'leave_mobile',
    ];

    protected $auditExclude = ['leave_address', 'leave_phone', 'leave_mobile'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'half_day' => 'boolean',
            'days' => 'decimal:2',
            'status' => LeaveStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class)->withTrashed();
    }

    public function filer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'filed_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
