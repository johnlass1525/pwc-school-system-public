<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of an OR. kind: downpayment (term set; enrollment set once enrolled), account (enrollment set),
 * other (non-tuition item, term set for the ledger).
 */
class PaymentLine extends Model
{
    protected $fillable = ['payment_id', 'enrollment_id', 'term_id', 'kind', 'description', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'kind' => LineKind::class];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }
}
