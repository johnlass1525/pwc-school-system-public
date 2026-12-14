<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\AccountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * An account of the chart of accounts. system_key marks the accounts the system posts to automatically (cash, student
 * receivables, fee revenues, discounts...); their code and name can change but they can't be deleted or deactivated.
 */
class ChartAccount extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['code', 'name', 'type', 'is_contra', 'parent_id', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['type' => AccountType::class, 'is_contra' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleting(function (ChartAccount $account) {
            if ($account->system_key) {
                throw ValidationException::withMessages(['code' => "{$account->code} {$account->name} is used by automatic postings and can't be deleted."]);
            }
            if ($account->lines()->exists()) {
                throw ValidationException::withMessages(['code' => "{$account->code} {$account->name} has journal entries; deactivate it instead."]);
            }
        });
    }

    /** Debit-normal: assets and expenses, flipped for contra accounts (allowance, accumulated depreciation, discounts). */
    public function isDebitNormal(): bool
    {
        return $this->type->isDebitNormal() !== $this->is_contra;
    }

    /** Balance on the account's normal side from debit and credit totals. */
    public function balanceFrom(float $debit, float $credit): float
    {
        return round($this->isDebitNormal() ? $debit - $credit : $credit - $debit, 2);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function label(): string
    {
        return "{$this->code} {$this->name}";
    }
}
