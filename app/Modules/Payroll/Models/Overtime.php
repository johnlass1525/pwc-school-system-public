<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * Approved overtime of an employee on a date. Paid in the regular payroll covering the date, at the overtime rate of
 * Payroll Setup, when the employee has overtime pay on and the run pays overtime.
 */
class Overtime extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'payroll_overtimes';

    protected $fillable = ['employee_id', 'work_date', 'hours', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'hours' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * A posted regular payroll covers the date: the entry can no longer change. With an employee, only the payroll
     * paying them counts (a posted consultants' payroll doesn't lock employees' overtime, nor the other way round).
     */
    public static function isLocked(string $date, ?int $employeeId = null): bool
    {
        $runs = PayrollRun::query()->where('type', 'regular')->where('status', 'posted')
            ->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->get();
        $employee = $employeeId ? Employee::query()->find($employeeId) : null;
        if (! $employee) {
            return $runs->isNotEmpty();
        }

        return $runs->contains(fn (PayrollRun $run) => PayrollRun::regularFor($employee, $run->period_year, $run->period_month, $run->cutoff)?->is($run));
    }

    public function locked(): bool
    {
        return self::isLocked($this->work_date->toDateString(), $this->employee_id);
    }
}
