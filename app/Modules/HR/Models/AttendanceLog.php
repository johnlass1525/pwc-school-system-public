<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\AttendanceLogPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** One row per employee per day: first punch in, last punch out, late/undertime minutes. */
#[UsePolicy(AttendanceLogPolicy::class)]
class AttendanceLog extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['employee_id', 'work_date', 'time_in', 'time_out', 'minutes_late', 'minutes_undertime', 'source', 'remarks', 'exception_status'];

    protected function casts(): array
    {
        return ['work_date' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
