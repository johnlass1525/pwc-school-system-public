<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A cut-off in which a pay item is not paid or deducted; the item goes on in the cut-offs after it. */
class PayItemSkip extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'payroll_pay_item_skips';

    protected $fillable = ['pay_item_id', 'period_year', 'period_month', 'cutoff', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['period_year' => 'integer', 'period_month' => 'integer', 'cutoff' => 'integer'];
    }

    public function payItem(): BelongsTo
    {
        return $this->belongsTo(PayItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return PayItem::cutoffLabel($this->period_year, $this->period_month, $this->cutoff);
    }
}
