<?php

namespace App\Modules\Payroll\Models;

use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** One employee's pay in a payroll run. */
class PayrollLine extends Model implements AuditableContract
{
    use Auditable;

    public const MONEY = ['rate', 'basic', 'absence_deduction', 'earnings', 'gross', 'sss_ee', 'sss_er', 'sss_ec', 'philhealth_ee', 'philhealth_er',
        'pagibig_ee', 'pagibig_er', 'peraa_ee', 'peraa_er', 'withholding_tax', 'other_deductions', 'net'];

    protected $fillable = ['payroll_run_id', 'employee_id', 'pay_basis', 'details', 'adjustments', ...self::MONEY];

    protected function casts(): array
    {
        return ['details' => 'array', 'adjustments' => 'array', ...array_fill_keys(self::MONEY, 'decimal:2')];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function employeeContributions(): float
    {
        return round((float) $this->sss_ee + (float) $this->philhealth_ee + (float) $this->pagibig_ee + (float) $this->peraa_ee, 2);
    }

    public function employerContributions(): float
    {
        return round((float) $this->sss_er + (float) $this->sss_ec + (float) $this->philhealth_er + (float) $this->pagibig_er + (float) $this->peraa_er, 2);
    }

    public function totalDeductions(): float
    {
        return round($this->employeeContributions() + (float) $this->withholding_tax + (float) $this->other_deductions, 2);
    }
}
