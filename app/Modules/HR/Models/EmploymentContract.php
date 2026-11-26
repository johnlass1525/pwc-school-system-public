<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\PayBasis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Position, status and pay rate for a period. Payroll reads the rate from the current contract. */
class EmploymentContract extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['employee_id', 'position_id', 'employment_status', 'starts_on', 'ends_on', 'pay_basis', 'rate', 'notes'];

    protected function casts(): array
    {
        return [
            'employment_status' => EmploymentStatus::class,
            'pay_basis' => PayBasis::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'rate' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }
}
