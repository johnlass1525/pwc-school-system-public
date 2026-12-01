<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Models\PaymentModification;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fee maintenance > Payment modification: correct an encoding error on an OR. Every change needs a reason and
 * is kept in payment_modifications (payments are audited too). Cancelled ORs can't be changed.
 */
class PaymentModificationService
{
    public function __construct(private LedgerService $ledger, private AssessmentService $assessments) {}

    public function changeAmount(Payment $payment, PaymentLine $line, float $amount, string $reason): Payment
    {
        $this->editable($payment, $reason);
        $this->ownLine($payment, $line);
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be above zero. To void the payment, cancel the OR.']);
        }

        if ($line->kind === LineKind::Account && $line->enrollment) {
            $room = round($this->ledger->balance($line->enrollment) + (float) $line->amount, 2);
            if ($amount > $room) {
                throw ValidationException::withMessages(['amount' => sprintf('The amount is more than the balance of %s (%s).', $line->enrollment->term->name, number_format($room, 2))]);
            }
        }

        return $this->apply($payment, 'amount', $reason, function () use ($payment, $line, $amount) {
            $old = ['line' => $line->description, 'amount' => (float) $line->amount, 'total' => (float) $payment->total];
            $line->update(['amount' => $amount]);
            $payment->update(['total' => round((float) $payment->lines()->sum('amount'), 2)]);

            return [$old, ['line' => $line->description, 'amount' => $amount, 'total' => (float) $payment->total]];
        });
    }

    public function changeDate(Payment $payment, string $date, string $reason): Payment
    {
        $this->editable($payment, $reason);
        $date = Carbon::parse($date)->startOfDay();
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['paid_on' => 'The date of payment can\'t be in the future.']);
        }

        return $this->apply($payment, 'date', $reason, function () use ($payment, $date) {
            $old = ['paid_on' => $payment->paid_on?->toDateString()];
            $payment->update(['paid_on' => $date->toDateString()]);

            return [$old, ['paid_on' => $date->toDateString()]];
        });
    }

    /** Payment mode = the assessment's payment scheme (no scheme = full payment); the term is re-assessed. */
    public function changeMode(Enrollment $enrollment, ?PaymentScheme $scheme, string $reason, ?Payment $payment = null): Assessment
    {
        $this->reason($reason);
        $assessment = Assessment::query()->with('scheme')->where('enrollment_id', $enrollment->id)->first();
        if (! $assessment) {
            throw ValidationException::withMessages(['payment_scheme_id' => "{$enrollment->term->name} is not assessed yet. Assess it first on the Assessment page."]);
        }
        if ($assessment->payment_scheme_id === $scheme?->id) {
            throw ValidationException::withMessages(['payment_scheme_id' => 'That is already the payment mode.']);
        }

        return DB::transaction(function () use ($enrollment, $scheme, $reason, $payment, $assessment) {
            $old = ['mode' => $assessment->scheme?->name ?? 'Full payment', 'net' => (float) $assessment->net];
            $saved = $this->assessments->assess($enrollment, $scheme);
            $this->log($payment, $enrollment, 'mode', $old, ['mode' => $scheme?->name ?? 'Full payment', 'net' => (float) $saved->net], $reason);

            return $saved;
        });
    }

    /**
     * Move a line of the OR to another school year / term. On a term the student is enrolled and assessed in it
     * pays that account (up to its balance); otherwise it becomes a downpayment for that term.
     */
    public function changeTerm(Payment $payment, PaymentLine $line, Term $term, string $reason): Payment
    {
        $this->editable($payment, $reason);
        $this->ownLine($payment, $line);
        if ($line->term_id === $term->id) {
            throw ValidationException::withMessages(['term_id' => 'The payment is already for that term.']);
        }

        $enrollment = Enrollment::query()->where('student_id', $payment->student_id)->where('term_id', $term->id)->first();
        $values = ['term_id' => $term->id];
        if ($line->kind !== LineKind::Other) {
            if ($enrollment && $enrollment->assessment()->exists()) {
                $balance = $this->ledger->balance($enrollment);
                if ((float) $line->amount > $balance) {
                    throw ValidationException::withMessages(['term_id' => sprintf('%s has a balance of %s only.', $term->name, number_format($balance, 2))]);
                }
                $values += ['enrollment_id' => $enrollment->id, 'kind' => LineKind::Account, 'description' => 'Tuition'];
            } else {
                $values += ['enrollment_id' => $enrollment?->id, 'kind' => LineKind::Downpayment, 'description' => 'Enrollment/downpayment'];
            }
        }

        return $this->apply($payment, 'term', $reason, function () use ($line, $values, $term) {
            $line->loadMissing('term');
            $old = ['line' => $line->description, 'term' => $line->term?->name, 'kind' => $line->kind->value];
            $line->update($values);

            return [$old, ['line' => $line->description, 'term' => $term->name, 'kind' => $line->kind->value]];
        });
    }

    /** @param  bool  $downpaymentOnly  the cashier's operation: only for ORs that are all downpayment */
    public function changeOrNo(Payment $payment, string $orNo, string $reason, bool $downpaymentOnly = false): Payment
    {
        $this->editable($payment, $reason);
        $orNo = trim($orNo);
        if ($orNo === '') {
            throw ValidationException::withMessages(['or_no' => 'Enter the new OR number.']);
        }
        if (Payment::query()->where('or_no', $orNo)->whereKeyNot($payment->id)->exists()) {
            throw ValidationException::withMessages(['or_no' => "OR {$orNo} is already used."]);
        }
        if ($orNo === $payment->or_no) {
            throw ValidationException::withMessages(['or_no' => 'That is already the OR number.']);
        }
        if ($downpaymentOnly && $payment->lines()->where('kind', '!=', LineKind::Downpayment->value)->exists()) {
            throw ValidationException::withMessages(['or_no' => 'This OR is not a downpayment only. Use "Change OR number".']);
        }

        return $this->apply($payment, $downpaymentOnly ? 'or_no_downpayment' : 'or_no', $reason, function () use ($payment, $orNo) {
            $old = ['or_no' => $payment->or_no];
            $payment->update(['or_no' => $orNo]);

            return [$old, ['or_no' => $orNo]];
        });
    }

    /** Which installment the payment is for (e.g. Downpayment, Prelim, Full payment); null = not set. */
    public function changeSchedule(Payment $payment, ?string $schedule, string $reason): Payment
    {
        $this->editable($payment, $reason);
        $schedule = filled($schedule) ? trim($schedule) : null;

        return $this->apply($payment, 'schedule', $reason, function () use ($payment, $schedule) {
            $old = ['schedule' => $payment->schedule];
            $payment->update(['schedule' => $schedule]);

            return [$old, ['schedule' => $schedule]];
        });
    }

    /** @param  array<string, mixed>  $data  method, check_no, bank, check_date, reference_no, payer */
    public function changePaymentInfo(Payment $payment, array $data, string $reason): Payment
    {
        $this->editable($payment, $reason);
        $method = $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::tryFrom((string) ($data['method'] ?? ''));
        if (! $method) {
            throw ValidationException::withMessages(['method' => 'Choose how it was paid.']);
        }
        if ($method === PaymentMethod::Check && (blank($data['check_no'] ?? null) || blank($data['bank'] ?? null))) {
            throw ValidationException::withMessages(['check_no' => 'A check payment needs the check number and bank.']);
        }
        if ($method === PaymentMethod::Card && blank($data['reference_no'] ?? null)) {
            throw ValidationException::withMessages(['reference_no' => 'A card / e-pay payment needs the approval or reference number.']);
        }

        $values = [
            'method' => $method,
            'check_no' => $method === PaymentMethod::Check ? $data['check_no'] : null,
            'bank' => $method === PaymentMethod::Check ? $data['bank'] : null,
            'check_date' => $method === PaymentMethod::Check ? ($data['check_date'] ?? null) : null,
            'reference_no' => $method === PaymentMethod::Card ? $data['reference_no'] : null,
            'payer' => filled($data['payer'] ?? null) ? $data['payer'] : null,
        ];

        return $this->apply($payment, 'payment_info', $reason, function () use ($payment, $values) {
            $describe = fn (Payment $p) => array_filter([
                'method' => $p->method?->getLabel(), 'check_no' => $p->check_no, 'bank' => $p->bank,
                'check_date' => $p->check_date?->toDateString(), 'reference_no' => $p->reference_no, 'payer' => $p->payer,
            ], fn ($v) => $v !== null);
            $old = $describe($payment);
            $payment->update($values);

            return [$old, $describe($payment->fresh())];
        });
    }

    /** Installment labels the payment can be for: Downpayment, the scheme's installments, Full payment. */
    public function scheduleOptions(Payment $payment): array
    {
        $enrollmentIds = $payment->lines()->whereNotNull('enrollment_id')->pluck('enrollment_id');
        $labels = Assessment::query()->with('scheme')->whereIn('enrollment_id', $enrollmentIds)->get()
            ->flatMap(fn (Assessment $a) => collect($a->scheme?->installments ?? [])->pluck('label'))
            ->filter()->unique()->values()->all();

        return array_values(array_unique(['Downpayment', ...$labels, 'Full payment']));
    }

    private function editable(Payment $payment, string $reason): void
    {
        $this->reason($reason);
        if ($payment->isCancelled()) {
            throw ValidationException::withMessages(['reason' => "OR {$payment->or_no} is cancelled and can't be changed."]);
        }
    }

    private function reason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw ValidationException::withMessages(['reason' => 'Give the reason for the change.']);
        }
    }

    private function ownLine(Payment $payment, PaymentLine $line): void
    {
        if ($line->payment_id !== $payment->id) {
            throw ValidationException::withMessages(['line_id' => 'That line is not on this OR.']);
        }
    }

    /** @param  callable(): array{0: array<string, mixed>, 1: array<string, mixed>}  $change */
    private function apply(Payment $payment, string $operation, string $reason, callable $change): Payment
    {
        return DB::transaction(function () use ($payment, $operation, $reason, $change) {
            Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            [$old, $new] = $change();
            $enrollmentId = $payment->lines()->whereNotNull('enrollment_id')->value('enrollment_id');
            $this->log($payment, $enrollmentId ? Enrollment::query()->find($enrollmentId) : null, $operation, $old, $new, $reason);

            return $payment->fresh(['lines.term', 'student']);
        });
    }

    private function log(?Payment $payment, ?Enrollment $enrollment, string $operation, array $old, array $new, string $reason): void
    {
        PaymentModification::query()->create([
            'payment_id' => $payment?->id,
            'enrollment_id' => $enrollment?->id,
            'operation' => $operation,
            'old_values' => $old,
            'new_values' => $new,
            'reason' => trim($reason),
            'user_id' => auth()->id(),
        ]);
    }
}
