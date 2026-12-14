<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Student accounts: one account per enrollment (school year / term).
 * Balance = assessment net + charges + refunds - discounts - scholarships - valid payments on account
 * (downpayments included). Non-tuition sales are charged and paid on the same OR, so they don't change it.
 */
class LedgerService
{
    public function balance(Enrollment $enrollment): float
    {
        return $this->account($enrollment)['balance'];
    }

    /** @return array{enrollment: Enrollment, assessed: float, adjustments: float, paid: float, balance: float} */
    public function account(Enrollment $enrollment): array
    {
        $assessed = (float) Assessment::query()->where('enrollment_id', $enrollment->id)->value('net');
        $adjustments = FeeAdjustment::query()->where('enrollment_id', $enrollment->id)->get()->sum(fn (FeeAdjustment $a) => $a->signedAmount());
        $paid = (float) PaymentLine::query()->where('enrollment_id', $enrollment->id)
            ->where('kind', '!=', LineKind::Other->value)
            ->whereHas('payment', fn ($q) => $q->where('status', PaymentStatus::Valid))
            ->sum('amount');

        return [
            'enrollment' => $enrollment,
            'assessed' => round($assessed, 2),
            'adjustments' => round($adjustments, 2),
            'paid' => round($paid, 2),
            'balance' => round($assessed + $adjustments - $paid, 2),
        ];
    }

    /** @return Collection<int, array{enrollment: Enrollment, assessed: float, adjustments: float, paid: float, balance: float}> oldest first */
    public function accounts(Student $student): Collection
    {
        return Enrollment::query()->with(['term.schoolYear', 'gradeLevel', 'program', 'assessment'])
            ->where('student_id', $student->id)
            ->orderBy('id')
            ->get()
            ->sortBy(fn (Enrollment $e) => [...$e->term->sortKey(), $e->id])->values()
            ->map(fn (Enrollment $e) => $this->account($e));
    }

    public function totalBalance(Student $student): float
    {
        return round($this->accounts($student)->sum('balance'), 2);
    }

    /**
     * Downpayments for terms the student isn't enrolled in yet.
     *
     * @return Collection<int, array{term: Term, amount: float}>
     */
    public function pendingDownpayments(Student $student): Collection
    {
        return PaymentLine::query()->with('term')
            ->where('kind', LineKind::Downpayment->value)
            ->whereNull('enrollment_id')
            ->whereHas('payment', fn ($q) => $q->where('student_id', $student->id)->where('status', PaymentStatus::Valid))
            ->get()
            ->groupBy('term_id')
            ->map(fn (Collection $lines) => ['term' => $lines->first()->term, 'amount' => round((float) $lines->sum('amount'), 2)])
            ->values();
    }

    /** Balance of the student's terms before the given term ("OLD ACCOUNTS"). */
    public function oldAccounts(Student $student, Term $term): float
    {
        return round($this->accounts($student)->filter(fn ($a) => $a['enrollment']->term->sortKey() < $term->sortKey())->sum('balance'), 2);
    }

    /**
     * Ledger lines of a term account in date order with the running balance, like the old system:
     * one debit per fee category, payments as "OR no. description - method" with who collected it,
     * non-tuition fees as one debit each, then one credit "OR no. - method" for the total that OR paid for them.
     *
     * @return array<int, array{date: ?CarbonInterface, particulars: string, collected_by: ?string, debit: float, credit: float, balance: float, cancelled: bool, tuition: bool}>
     */
    public function entries(Enrollment $enrollment, float $opening = 0.0): array
    {
        $rows = [];
        $row = fn ($date, string $particulars, float $debit, float $credit, int $order, ?string $by = null, bool $tuition = true, bool $cancelled = false) => compact('date', 'particulars', 'debit', 'credit', 'order', 'tuition', 'cancelled') + ['collected_by' => $by];

        $assessment = Assessment::query()->with(['lines', 'scheme'])->where('enrollment_id', $enrollment->id)->first();
        if ($assessment) {
            foreach (FeeCategory::cases() as $i => $category) {
                $amount = (float) $assessment->lines->where('category', $category)->sum('amount');
                if ($amount > 0) {
                    $rows[] = $row($assessment->assessed_at, self::ledgerLabel($category), $amount, 0, $i);
                }
            }
            if ((float) $assessment->discount > 0) {
                $rows[] = $row($assessment->assessed_at, 'Discount ('.$assessment->scheme?->name.')', 0, (float) $assessment->discount, 6);
            }
        }

        foreach (FeeAdjustment::query()->with('adjuster')->where('enrollment_id', $enrollment->id)->get() as $a) {
            $particulars = $a->description.($a->percent !== null ? sprintf(' ::: %s%% Tuition', number_format((float) $a->percent, 4)) : '').' ('.$a->type->getLabel().')';
            $rows[] = $row($a->adjusted_on, $particulars, $a->type->isCredit() ? 0 : (float) $a->amount, $a->type->isCredit() ? (float) $a->amount : 0, 8, $a->adjuster?->name);
        }

        $lines = PaymentLine::query()->with('payment.receiver')->where('enrollment_id', $enrollment->id)->get()
            ->merge($this->otherPayments($enrollment));

        foreach ($lines->where('kind', '!=', LineKind::Other) as $line) {
            $p = $line->payment;
            $cancelled = $p->isCancelled();
            $label = "{$p->or_no} {$line->description} - {$p->method->getLabel()}".($cancelled ? ' (cancelled)' : '');
            $rows[] = $row($p->paid_on, $label, 0, (float) $line->amount, 10, $p->receiver?->name, true, $cancelled);
        }

        // Non-tuition fees: each fee is a debit; the OR that paid them is one credit for their total.
        foreach ($lines->where('kind', LineKind::Other)->groupBy('payment_id') as $paid) {
            $p = $paid->first()->payment;
            $cancelled = $p->isCancelled();
            foreach ($paid as $line) {
                $rows[] = $row($p->paid_on, $line->description, (float) $line->amount, 0, 9, null, false, $cancelled) + ['seq' => [$p->id, 0]];
            }
            $label = "{$p->or_no} - {$p->method->getLabel()}".($cancelled ? ' (cancelled)' : '');
            $rows[] = $row($p->paid_on, $label, 0, round((float) $paid->sum('amount'), 2), 9, $p->receiver?->name, false, $cancelled) + ['seq' => [$p->id, 1]];
        }

        // An OR's fees are listed right above its credit.
        usort($rows, fn ($a, $b) => [$a['date']?->toDateString(), $a['order'], $a['seq'] ?? []] <=> [$b['date']?->toDateString(), $b['order'], $b['seq'] ?? []]);

        $balance = $opening;
        foreach ($rows as &$r) {
            if (! $r['cancelled']) {
                $balance = round($balance + $r['debit'] - $r['credit'], 2);
            }
            $r['balance'] = $balance;
            unset($r['order'], $r['seq']);
        }

        return $rows;
    }

    /**
     * Non-tuition payments of the term (Other School Fees, other payments on Assessed Fees): paid when bought, so
     * they are listed on the ledger and the assessment but do not change the term's balance.
     *
     * @return Collection<int, PaymentLine> oldest first, cancelled ORs included
     */
    public function otherPayments(Enrollment $enrollment): Collection
    {
        return PaymentLine::query()->with('payment.receiver')
            ->where('kind', LineKind::Other->value)
            ->where('term_id', $enrollment->term_id)
            ->whereHas('payment', fn ($p) => $p->where('student_id', $enrollment->student_id))
            ->orderBy('id')
            ->get();
    }

    public static function ledgerLabel(FeeCategory $category): string
    {
        return match ($category) {
            FeeCategory::Tuition => 'Tuition Fee',
            FeeCategory::Miscellaneous => 'Miscellaneous Fee',
            FeeCategory::OtherCharge => 'Other Charges',
            FeeCategory::OtherSchoolFee => 'Other School Fees',
            FeeCategory::SchoolFacilities => 'School Facilities Fees',
        };
    }
}
