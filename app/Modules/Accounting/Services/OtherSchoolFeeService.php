<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Other School Fees (Payment menu): fees paid at the cashier when needed (books, uniforms, tours, IDs...), picked
 * from the school year's list of other school fees marked "paid at the cashier". One OR for several fees, recorded
 * for a school year and semester (Full year for Pre-Nursery to Grade 10 and Senior High).
 */
class OtherSchoolFeeService
{
    public function __construct(private PaymentService $payments) {}

    /** @return Collection<int, Fee> the school year's list, by name */
    public function list(int $schoolYearId): Collection
    {
        return Fee::query()
            ->where('school_year_id', $schoolYearId)
            ->where('category', FeeCategory::OtherSchoolFee)
            ->where('pay_at_cashier', true)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /** A list price of ₱1.00 or less is the old list's "amount typed at payment". */
    public static function hasSetPrice(Fee $fee): bool
    {
        return (float) $fee->amount > 1;
    }

    /**
     * Record one OR for the chosen fees, for the given school year and semester (its list of other school fees).
     *
     * @param  array<string, mixed>  $receipt  or_no, paid_on, method, payer, check / card details, remarks
     * @param  array<int, array{fee_id: mixed, quantity: mixed, amount: mixed}>  $items
     *
     * @throws ValidationException
     */
    public function pay(Student $student, Term $term, array $receipt, array $items): Payment
    {
        $list = $this->list($term->school_year_id)->keyBy('id');
        $lines = [];
        foreach (array_values($items) as $i => $item) {
            $fee = $list->get((int) ($item['fee_id'] ?? 0));
            if (! $fee) {
                throw ValidationException::withMessages(["items.{$i}.fee_id" => 'Choose a fee from this school year\'s list.']);
            }
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $amount = round((float) ($item['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages(["items.{$i}.amount" => "Enter the amount for {$fee->name}."]);
            }
            $lines[] = ['description' => $quantity > 1 ? "{$fee->name} x{$quantity}" : $fee->name, 'amount' => $amount];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one fee.']);
        }

        return $this->payments->record($student, $receipt, 0, $term->id, $lines);
    }
}
