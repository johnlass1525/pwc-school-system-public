<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A general journal entry: balanced debit / credit lines. kind auto = posted from an assessment, OR or fee
 * adjustment (source_type / source_id); manual = encoded on the General Journal; reversal = cancels another entry
 * (reverses_id). Entries are never edited: a correction is a reversal and a new entry.
 */
class JournalEntry extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const SOURCES = ['assessment' => 'Assessment', 'payment' => 'Official receipt', 'fee_adjustment' => 'Fee adjustment'];

    protected $fillable = ['entry_no', 'entry_date', 'description', 'kind', 'source_type', 'source_id', 'reference', 'reverses_id', 'reversed_by_id', 'total', 'posted_by'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'total' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderByDesc('debit')->orderBy('id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isReversed(): bool
    {
        return $this->reversed_by_id !== null;
    }

    public function sourceLabel(): string
    {
        return match ($this->kind) {
            'manual' => 'Manual entry',
            'reversal' => 'Reversal',
            default => self::SOURCES[$this->source_type] ?? 'Automatic',
        };
    }
}
