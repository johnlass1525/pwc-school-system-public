<?php

namespace App\Modules\Payroll\Models;

use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A recurring allowance (earning) or deduction of an employee, per cut-off. A deduction with a loan amount is a loan:
 * deducted each cut-off until the loan is paid, the last deduction being the balance. Paused items and skipped cut-offs
 * are left out of the payroll.
 */
class PayItem extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const KINDS = ['earning' => 'Earning / allowance', 'deduction' => 'Deduction'];

    public const CUTOFFS = ['both' => 'Every cut-off', 'first' => '1st cut-off only', 'second' => '2nd cut-off only'];

    protected $table = 'payroll_pay_items';

    protected $fillable = ['employee_id', 'kind', 'name', 'amount', 'loan_amount', 'taxable', 'cutoff', 'starts_on', 'ends_on', 'paused', 'remarks'];

    protected $attributes = ['paused' => false];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'loan_amount' => 'decimal:2', 'taxable' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date', 'paused' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (PayItem $item): void {
            if ($item->kind !== 'deduction') {
                $item->loan_amount = null;
            }
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function skips(): HasMany
    {
        return $this->hasMany(PayItemSkip::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class);
    }

    /**
     * Items in effect during the run's period and paid on its cut-off, not paused and not skipped for it; a loan with
     * a payment through payroll set for the cut-off is included in any case.
     */
    public function scopeForRun(Builder $query, PayrollRun $run): Builder
    {
        $inCutoff = fn ($q) => $q->where('period_year', $run->period_year)->where('period_month', $run->period_month)->where('cutoff', $run->cutoff);

        return $query->where(fn ($q) => $q
            ->where(fn ($regular) => $regular->whereIn('cutoff', ['both', $run->cutoff === 1 ? 'first' : 'second'])
                ->where('paused', false)
                ->whereDoesntHave('skips', $inCutoff)
                ->where(fn ($d) => $d->whereNull('starts_on')->orWhereDate('starts_on', '<=', $run->period_to))
                ->where(fn ($d) => $d->whereNull('ends_on')->orWhereDate('ends_on', '>=', $run->period_from)))
            ->orWhereHas('payments', fn ($p) => $inCutoff($p->where('method', 'payroll'))));
    }

    public function isLoan(): bool
    {
        return $this->kind === 'deduction' && $this->loan_amount !== null && (float) $this->loan_amount > 0;
    }

    /**
     * Amount deducted for this item in payroll runs.
     *
     * @param  bool  $postedOnly  only posted runs (else drafts too)
     */
    public function deducted(bool $postedOnly = true, ?int $exceptRunId = null): float
    {
        return round((float) PayrollLine::query()->where('employee_id', $this->employee_id)
            ->whereHas('run', fn ($q) => $q->where('type', 'regular')
                ->when($postedOnly, fn ($r) => $r->where('status', 'posted'))
                ->when($exceptRunId, fn ($r) => $r->whereKeyNot($exceptRunId)))
            ->get(['details'])
            ->sum(fn (PayrollLine $line) => collect($line->details['deductions'] ?? [])
                ->where('pay_item_id', $this->id)->sum('amount')), 2);
    }

    /** Amount paid on the loan outside payroll (cash / bank). */
    public function paidOutside(): float
    {
        return round((float) $this->payments()->where('method', 'cash')->sum('amount'), 2);
    }

    /** Loan balance after the posted payrolls and the payments outside payroll; null for items that are not loans. */
    public function balance(): ?float
    {
        return $this->isLoan() ? max(0.0, round((float) $this->loan_amount - $this->deducted() - $this->paidOutside(), 2)) : null;
    }

    /** The payment through payroll set for a cut-off, if any. */
    public function payrollPaymentFor(int $year, int $month, int $cutoff): ?LoanPayment
    {
        return $this->payments()->where('method', 'payroll')
            ->where('period_year', $year)->where('period_month', $month)->where('cutoff', $cutoff)->latest('id')->first();
    }

    /**
     * Amount per cut-off that pays a loan within a term: rounded up to the centavo, so the last deduction is smaller.
     *
     * @param  int  $months  term in months
     */
    public static function installment(float $loanAmount, int $months, string $cutoff): float
    {
        $count = max(1, $months) * ($cutoff === 'both' ? 2 : 1);

        return ceil(round($loanAmount / $count, 6) * 100) / 100;
    }

    public static function cutoffLabel(int $year, int $month, int $cutoff): string
    {
        return Carbon::create($year, $month, 1)->format('F Y').', '.($cutoff === 1 ? '1st' : '2nd').' cut-off';
    }

    /**
     * Cut-offs the item applies to that are not posted yet, from the current one: "year-month-cutoff" => label.
     *
     * @param  bool  $anyCutoff  every cut-off, whatever the item's schedule (for a payment through payroll)
     * @return array<string, string>
     */
    public function upcomingCutoffs(int $count = 12, bool $anyCutoff = false): array
    {
        $payees = PayrollRun::payeesOf($this->employee?->currentContract);
        $posted = PayrollRun::query()->where('type', 'regular')->where('payees', $payees)->where('status', 'posted')->get(['period_year', 'period_month', 'cutoff'])
            ->map(fn (PayrollRun $r) => "{$r->period_year}-{$r->period_month}-{$r->cutoff}")->all();
        $skipped = $this->skips()->get()->map(fn (PayItemSkip $s) => "{$s->period_year}-{$s->period_month}-{$s->cutoff}")->all();
        $month = today()->startOfMonth();
        if (! $anyCutoff && $this->starts_on && $this->starts_on->copy()->startOfMonth()->gt($month)) {
            $month = $this->starts_on->copy()->startOfMonth();
        }
        $options = [];
        for ($i = 0; count($options) < $count && $i < $count * 2 + 4; $i++) {
            $cutoff = $i % 2 + 1;
            $date = $month->copy()->addMonthsNoOverflow(intdiv($i, 2));
            if (! $anyCutoff && ! in_array($this->cutoff, ['both', $cutoff === 1 ? 'first' : 'second'], true)) {
                continue;
            }
            if (! $anyCutoff && $this->ends_on && $date->copy()->day($cutoff === 1 ? 1 : 16)->gt($this->ends_on)) {
                break;
            }
            $key = "{$date->year}-{$date->month}-{$cutoff}";
            if (! in_array($key, $posted, true)) {
                $options[$key] = self::cutoffLabel($date->year, $date->month, $cutoff).(! $anyCutoff && in_array($key, $skipped, true) ? ' (skipped: choose to deduct again)' : '');
            }
        }

        return $options;
    }
}
