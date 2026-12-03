<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cashier: official receipts (pay on account and non-tuition items), cancelling ORs, daily collection. */
class PaymentService
{
    public function __construct(private LedgerService $ledger) {}

    /** Last numeric OR + 1, keeping its zero padding ("0001234" -> "0001235"). */
    public function nextOrNo(): string
    {
        $last = Payment::query()->latest('id')->limit(50)->pluck('or_no')
            ->first(fn ($no) => ctype_digit((string) $no));

        if ($last === null) {
            return '0000001';
        }

        return str_pad((string) ((int) $last + 1), strlen($last), '0', STR_PAD_LEFT);
    }

    /**
     * Record an official receipt.
     *
     * @param  array<string, mixed>  $data  or_no, paid_on, method, check_no, bank, check_date, reference_no, payer, remarks
     * @param  float  $onAccount  amount paid on the student's term accounts (or the downpayment)
     * @param  int|null  $termId  term to pay: enrolled = pay that account; not enrolled yet = downpayment;
     *                            null = oldest balance first
     * @param  array<int, array{description: string, amount: mixed}>  $items  non-tuition items
     */
    public function record(Student $student, array $data, float $onAccount, ?int $termId, array $items = [], ?User $by = null): Payment
    {
        $onAccount = round(max(0, $onAccount), 2);
        $items = collect($items)
            ->filter(fn ($i) => trim((string) ($i['description'] ?? '')) !== '' || (float) ($i['amount'] ?? 0) != 0)
            ->map(fn ($i) => ['description' => trim((string) ($i['description'] ?? '')), 'amount' => round((float) ($i['amount'] ?? 0), 2)])
            ->values();

        $this->validateDetails($data);
        foreach ($items as $item) {
            if ($item['description'] === '' || $item['amount'] <= 0) {
                throw ValidationException::withMessages(['items' => 'Each other payment needs a description and an amount above zero.']);
            }
        }

        $total = round($onAccount + $items->sum('amount'), 2);
        if ($total <= 0) {
            throw ValidationException::withMessages(['on_account' => 'Enter the amount paid on account or add another payment item.']);
        }

        return DB::transaction(function () use ($student, $data, $onAccount, $termId, $items, $total, $by) {
            // Lock the student so two cashiers can't both pay off the same balance.
            Student::query()->whereKey($student->id)->lockForUpdate()->first();
            $lines = $onAccount > 0 ? $this->allocate($student, $onAccount, $termId) : [];
            // Non-tuition items always belong to a semester, so they show on that term's ledger and assessment:
            // the one paid for, else the student's latest enrollment, else the default term for the student's level.
            $itemTermId = $termId
                ?? Enrollment::query()->where('student_id', $student->id)->latest('id')->value('term_id')
                ?? Term::defaultFor($student->gradeLevel?->department)?->id;

            $payment = Payment::query()->create([
                'or_no' => trim((string) $data['or_no']),
                'student_id' => $student->id,
                'paid_on' => $data['paid_on'] ?? today()->toDateString(),
                'method' => $data['method'],
                'check_no' => $data['check_no'] ?? null,
                'bank' => $data['bank'] ?? null,
                'check_date' => $data['check_date'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'payer' => $data['payer'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'total' => $total,
                'received_by' => ($by ?? auth()->user())?->id,
                'status' => PaymentStatus::Valid,
            ]);

            $payment->lines()->createMany([
                ...$lines,
                ...$items->map(fn ($i) => ['enrollment_id' => null, 'term_id' => $itemTermId, 'kind' => LineKind::Other, ...$i])->all(),
            ]);

            return $payment->load('lines');
        });
    }

    /** @param  array<string, mixed>  $data */
    private function validateDetails(array $data): void
    {
        $orNo = trim((string) ($data['or_no'] ?? ''));
        $errors = [];

        if ($orNo === '') {
            $errors['or_no'] = 'Enter the OR number.';
        } elseif (Payment::query()->where('or_no', $orNo)->exists()) {
            $errors['or_no'] = "OR {$orNo} is already used.";
        }

        $method = $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::tryFrom((string) ($data['method'] ?? ''));
        if (! $method) {
            $errors['method'] = 'Choose how it was paid.';
        } elseif ($method === PaymentMethod::Check && (blank($data['check_no'] ?? null) || blank($data['bank'] ?? null))) {
            $errors['check_no'] = 'A check payment needs the check number and bank.';
        } elseif ($method === PaymentMethod::Card && blank($data['reference_no'] ?? null)) {
            $errors['reference_no'] = 'A card / e-pay payment needs the approval or reference number.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return array<int, array{enrollment_id: ?int, term_id: int, kind: LineKind, description: string, amount: float}> */
    private function allocate(Student $student, float $amount, ?int $termId): array
    {
        if ($termId) {
            $term = Term::query()->findOrFail($termId);
            $enrollment = Enrollment::query()->where('student_id', $student->id)->where('term_id', $termId)->first();

            // Not enrolled yet, or enrolled but not assessed: a downpayment for the term.
            if (! $enrollment || ! $enrollment->assessment()->exists()) {
                return [[
                    'enrollment_id' => $enrollment?->id,
                    'term_id' => $termId,
                    'kind' => LineKind::Downpayment,
                    'description' => 'Enrollment/downpayment',
                    'amount' => $amount,
                ]];
            }

            $accounts = $this->ledger->accounts($student)->filter(fn ($a) => $a['enrollment']->id === $enrollment->id && $a['balance'] > 0);
            if ($accounts->isEmpty()) {
                throw ValidationException::withMessages(['term_id' => "{$term->name} has no balance to pay."]);
            }
        } else {
            $accounts = $this->ledger->accounts($student)->filter(fn ($a) => $a['balance'] > 0);
            if ($accounts->isEmpty()) {
                throw ValidationException::withMessages(['on_account' => 'The student has no balance. For a downpayment before enrollment, choose the term.']);
            }
        }

        $balance = round($accounts->sum('balance'), 2);
        if ($amount > $balance) {
            throw ValidationException::withMessages(['on_account' => sprintf('The amount is more than the balance (%s).', number_format($balance, 2))]);
        }

        $lines = [];
        foreach ($accounts as $account) {
            if ($amount <= 0) {
                break;
            }
            $pay = round(min($amount, $account['balance']), 2);
            $amount = round($amount - $pay, 2);
            $lines[] = [
                'enrollment_id' => $account['enrollment']->id,
                'term_id' => $account['enrollment']->term_id,
                'kind' => LineKind::Account,
                'description' => 'Tuition',
                'amount' => $pay,
            ];
        }

        return $lines;
    }

    public function cancel(Payment $payment, string $reason, ?User $by = null): Payment
    {
        if ($payment->isCancelled()) {
            throw ValidationException::withMessages(['reason' => "OR {$payment->or_no} is already cancelled."]);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason for cancelling the OR.']);
        }

        $payment->update([
            'status' => PaymentStatus::Cancelled,
            'cancel_reason' => trim($reason),
            'cancelled_by' => ($by ?? auth()->user())?->id,
            'cancelled_at' => now(),
        ]);

        return $payment;
    }

    /**
     * Payments in a date range (optionally one cashier), with totals.
     *
     * @return array{payments: Collection<int, Payment>, valid: Collection<int, Payment>, cancelled: Collection<int, Payment>, by_method: array<string, float>, by_cashier: array<string, float>, total: float}
     */
    public function collection(string $from, string $to, ?int $cashierId = null): array
    {
        $payments = Payment::query()->with(['student', 'receiver', 'lines'])
            ->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->when($cashierId, fn ($q) => $q->where('received_by', $cashierId))
            ->orderBy('paid_on')->orderBy('or_no')
            ->get();

        $valid = $payments->reject->isCancelled()->values();

        return [
            'payments' => $payments,
            'valid' => $valid,
            'cancelled' => $payments->filter->isCancelled()->values(),
            'by_method' => collect(PaymentMethod::cases())
                ->mapWithKeys(fn (PaymentMethod $m) => [$m->getLabel() => round((float) $valid->where('method', $m)->sum('total'), 2)])
                ->all(),
            'by_cashier' => $valid->groupBy(fn (Payment $p) => $p->receiver?->name ?? '-')
                ->map(fn ($group) => round((float) $group->sum('total'), 2))->all(),
            'total' => round((float) $valid->sum('total'), 2),
        ];
    }

    /**
     * "Term to pay" choices, term id => label: enrolled terms with a balance, enrolled terms not assessed yet,
     * and terms open for enrollment the student isn't enrolled in (downpayment).
     *
     * @return array<int, string>
     */
    public function payableTerms(Student $student): array
    {
        $options = [];
        foreach ($this->ledger->accounts($student) as $a) {
            $e = $a['enrollment'];
            if (! $e->assessment()->exists()) {
                $options[$e->term_id] = "{$e->term->name} (enrolled, not assessed: downpayment)";
            } elseif ($a['balance'] > 0) {
                $options[$e->term_id] = sprintf('%s (balance %s)', $e->term->name, number_format($a['balance'], 2));
            }
        }

        $enrolled = Enrollment::query()->where('student_id', $student->id)->pluck('term_id')->all();
        // College / SHS pay per semester, basic education for the full year.
        $department = $student->gradeLevel?->department ?? $student->program?->department;
        Term::query()->where('enrollment_open', true)->whereNotIn('id', $enrolled)->get()
            ->filter(fn (Term $t) => ! $department || $department->acceptsTerm($t->type))
            ->sortByDesc(fn (Term $t) => $t->schoolYear->starts_on)
            ->each(function (Term $t) use (&$options) {
                $options[$t->id] = "{$t->name} (downpayment before enrollment)";
            });

        return $options;
    }
}
