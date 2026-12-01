<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Registrar\Models\Enrollment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One correction made on Fee maintenance > Payment modification. Not editable. */
class PaymentModification extends Model
{
    /** operation => label, in the order of the old system's page */
    public const OPERATIONS = [
        'amount' => 'Change amount paid',
        'date' => 'Change date of payment',
        'mode' => 'Change payment mode (full or installment)',
        'term' => 'Change payment school year information',
        'or_no_downpayment' => 'Change OR number (downpayment)',
        'schedule' => 'Change payment schedule information',
        'payment_info' => 'Change payment info (cash / check)',
        'or_no' => 'Change OR number',
    ];

    protected $fillable = ['payment_id', 'enrollment_id', 'operation', 'old_values', 'new_values', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
