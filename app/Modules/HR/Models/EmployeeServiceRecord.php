<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\HrSetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(HrSetupPolicy::class)]
class EmployeeServiceRecord extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'position', 'office_department', 'employment_status', 'is_administrative',
        'started_on', 'ended_on', 'responsibilities', 'remarks',
    ];

    protected function casts(): array
    {
        return ['is_administrative' => 'boolean', 'started_on' => 'date', 'ended_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
