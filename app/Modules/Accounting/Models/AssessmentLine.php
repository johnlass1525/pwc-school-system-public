<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\FeeCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentLine extends Model
{
    protected $fillable = ['assessment_id', 'fee_id', 'category', 'description', 'quantity', 'rate', 'amount', 'counts_as_tuition'];

    protected function casts(): array
    {
        return [
            'category' => FeeCategory::class,
            'quantity' => 'decimal:1',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'counts_as_tuition' => 'boolean',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class)->withTrashed();
    }
}
