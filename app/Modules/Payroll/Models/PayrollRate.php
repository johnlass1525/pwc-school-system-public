<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A version of a payroll rate table (Payroll Setup), in effect from its date until the next version. */
class PayrollRate extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const KINDS = ['sss' => 'SSS', 'philhealth' => 'PhilHealth', 'pagibig' => 'Pag-IBIG', 'peraa' => 'PERAA', 'tax' => 'Withholding tax', 'general' => 'General', 'loans' => 'Loan cap'];

    protected $fillable = ['kind', 'effective_from', 'settings', 'remarks', 'created_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'settings' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
