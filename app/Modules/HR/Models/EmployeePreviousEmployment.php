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
class EmployeePreviousEmployment extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'company_name', 'address', 'phone_number', 'position', 'is_administrative',
        'employment_status', 'office_department', 'salary', 'started_on', 'ended_on',
        'probationary_period', 'regular_period', 'responsibilities', 'achievements', 'reason_for_leaving',
    ];

    protected function casts(): array
    {
        return ['is_administrative' => 'boolean', 'salary' => 'decimal:2', 'started_on' => 'date', 'ended_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
