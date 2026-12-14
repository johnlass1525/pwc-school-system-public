<?php

namespace App\Modules\Payroll\Models;

use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A recurring allowance (earning) or deduction of an employee, per cut-off. */
class PayItem extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const KINDS = ['earning' => 'Earning / allowance', 'deduction' => 'Deduction'];

    public const CUTOFFS = ['both' => 'Every cut-off', 'first' => '1st cut-off only', 'second' => '2nd cut-off only'];

    protected $table = 'payroll_pay_items';

    protected $fillable = ['employee_id', 'kind', 'name', 'amount', 'taxable', 'cutoff', 'starts_on', 'ends_on', 'remarks'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'taxable' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Items in effect during the run's period and paid on its cut-off. */
    public function scopeForRun(Builder $query, PayrollRun $run): Builder
    {
        return $query->whereIn('cutoff', ['both', $run->cutoff === 1 ? 'first' : 'second'])
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $run->period_to))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $run->period_from));
    }
}
