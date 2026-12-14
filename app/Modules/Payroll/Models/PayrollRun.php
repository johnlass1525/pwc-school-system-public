<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\Accounting\Models\JournalEntry;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A semi-monthly payroll: one per month and cut-off (1st: 1st-15th, 2nd: 16th-end). Draft until posted. */
class PayrollRun extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['period_year', 'period_month', 'cutoff', 'period_from', 'period_to', 'pay_date', 'status', 'remarks',
        'generated_by', 'posted_at', 'posted_by', 'journal_entry_id'];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer', 'period_month' => 'integer', 'cutoff' => 'integer',
            'period_from' => 'date', 'period_to' => 'date', 'pay_date' => 'date', 'posted_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    /** "December 2026, 2nd cut-off (Dec 16-31)" */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => $this->period_from?->format('F Y').', '.($this->cutoff === 1 ? '1st' : '2nd').' cut-off ('
            .$this->period_from?->format('M j').'-'.$this->period_to?->format('j').')');
    }
}
