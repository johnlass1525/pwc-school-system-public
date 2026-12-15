<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * An advance or full payment of a loan: paid outside payroll (cash) or deducted in a chosen payroll cut-off instead of
 * the usual amount (the whole balance when full_balance). Later cut-offs deduct the usual amount until the loan is paid.
 */
class LoanPayment extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const METHODS = ['cash' => 'Outside payroll (cash / bank)', 'payroll' => 'Through payroll (in a cut-off)'];

    protected $table = 'payroll_loan_payments';

    protected $fillable = ['pay_item_id', 'method', 'full_balance', 'amount', 'paid_on', 'reference', 'period_year', 'period_month', 'cutoff', 'remarks', 'created_by'];

    protected function casts(): array
    {
        return ['full_balance' => 'boolean', 'amount' => 'decimal:2', 'paid_on' => 'date', 'period_year' => 'integer', 'period_month' => 'integer', 'cutoff' => 'integer'];
    }

    public function payItem(): BelongsTo
    {
        return $this->belongsTo(PayItem::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCash(): bool
    {
        return $this->method === 'cash';
    }

    public function cutoffKey(): ?string
    {
        return $this->isCash() ? null : "{$this->period_year}-{$this->period_month}-{$this->cutoff}";
    }

    public function label(): string
    {
        if ($this->isCash()) {
            return ($this->full_balance ? 'Full payment' : 'Advance payment').' outside payroll, '.$this->paid_on?->format('M j, Y')
                .(filled($this->reference) ? " (ref. {$this->reference})" : '');
        }

        return ($this->full_balance ? 'Full balance' : 'Advance of '.number_format((float) $this->amount, 2)).' through payroll, '
            .PayItem::cutoffLabel($this->period_year, $this->period_month, $this->cutoff);
    }
}
