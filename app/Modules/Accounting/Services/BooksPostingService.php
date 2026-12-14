<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\AssessmentLine;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Keeps the books in step with Fees & Assessment, automatically:
 * - **Assessment** (dated when assessed): Dr Accounts Receivable - Students (net) and Tuition Discounts (payment scheme
 *   discount); Cr the revenue of each fee category (tuition and fees counted as tuition, miscellaneous, other charges,
 *   other assessed fees).
 * - **Official receipt** (dated paid on): Dr Cash on Hand (cash), Checks on Hand (check) or Cash in Bank (card / e-pay)
 *   for the OR total; Cr Accounts Receivable - Students for payments on account and downpayments, Other School Fees
 *   and Sales for non-tuition items.
 * - **Fee adjustment** (dated adjusted on): discount / scholarship Dr Discounts / Scholarships Granted, Cr receivable;
 *   added charge Dr receivable, Cr Other Income; refund Dr receivable, Cr Cash on Hand; old balance (carried over from
 *   the old system, dated as of the cut-off) Dr receivable, Cr Retained Earnings.
 * A change (re-assessment, OR modification, cancelled OR, edited or deleted adjustment) reverses the entry, dated the
 * day of the change, and posts the corrected one. Changes are queued and posted once the database transaction commits.
 */
class BooksPostingService
{
    /** @var array<string, true> sources waiting for the transaction to commit */
    private array $queued = [];

    /** @var array<string, int> system key => account id */
    private array $accounts = [];

    public function __construct(private JournalService $journal) {}

    /** Called by the model events of assessments, ORs, OR lines and fee adjustments. */
    public function queue(Model $source): void
    {
        [$type, $id] = $this->sourceKey($source);
        if (! $type || ! $id || ! config('accounting.post_books', true)) {
            return;
        }
        $key = "{$type}:{$id}";
        if (isset($this->queued[$key])) {
            return;
        }
        $this->queued[$key] = true;
        DB::afterCommit(function () use ($type, $id, $key) {
            unset($this->queued[$key]);
            $this->syncSource($type, $id);
        });
    }

    /** @return array{0: ?string, 1: ?int} */
    private function sourceKey(Model $source): array
    {
        return match (true) {
            $source instanceof Assessment => ['assessment', $source->id],
            $source instanceof AssessmentLine => ['assessment', $source->assessment_id],
            $source instanceof Payment => ['payment', $source->id],
            $source instanceof PaymentLine => ['payment', $source->payment_id],
            $source instanceof FeeAdjustment => ['fee_adjustment', $source->id],
            default => [null, null],
        };
    }

    /** Brings one source's entry up to date: nothing, a reversal, a new entry, or both. */
    public function syncSource(string $type, int $id): ?JournalEntry
    {
        $expected = $this->expected($type, $id);
        $active = JournalEntry::query()->with('lines')->where('source_type', $type)->where('source_id', $id)
            ->where('kind', 'auto')->whereNull('reversed_by_id')->latest('id')->first();

        if ($active && $expected && $this->sameLines($active, $expected['lines'])
            && ($expected['keep_date'] || $active->entry_date->toDateString() === $expected['date'])) {
            return $active;
        }

        return DB::transaction(function () use ($active, $expected, $type, $id) {
            if ($active) {
                $date = max(today()->toDateString(), $active->entry_date->toDateString());
                $this->journal->reverse($active, $date, $expected ? 'corrected' : 'cancelled / removed');
            }
            if (! $expected) {
                return null;
            }

            return $this->journal->post([
                'entry_date' => $expected['date'], 'description' => $expected['description'], 'kind' => 'auto',
                'source_type' => $type, 'source_id' => $id, 'reference' => $expected['reference'],
            ], $expected['lines']);
        });
    }

    /** Posts or corrects every assessment, OR and fee adjustment (first set-up, and checks). @return array<string, int> */
    public function syncAll(): array
    {
        $count = ['assessment' => 0, 'payment' => 0, 'fee_adjustment' => 0];
        $sources = [
            'assessment' => Assessment::query()->pluck('id'),
            'payment' => Payment::query()->pluck('id'),
            'fee_adjustment' => FeeAdjustment::withTrashed()->pluck('id'),
        ];
        foreach ($sources as $type => $ids) {
            foreach ($ids as $id) {
                $this->syncSource($type, $id);
                $count[$type]++;
            }
        }

        return $count;
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function sameLines(JournalEntry $entry, array $lines): bool
    {
        $key = fn ($l) => implode('|', [(int) $l['chart_account_id'], number_format((float) $l['debit'], 2, '.', ''), number_format((float) $l['credit'], 2, '.', ''), (int) ($l['student_id'] ?? 0)]);
        $have = $entry->lines->map(fn ($l) => $key($l->only(['chart_account_id', 'debit', 'credit', 'student_id'])))->sort()->values()->all();
        $want = collect($lines)->filter(fn ($l) => round((float) $l['debit'], 2) != 0 || round((float) $l['credit'], 2) != 0)->map($key)->sort()->values()->all();

        return $have === $want;
    }

    /**
     * The entry a source should have now; null = none (cancelled OR, deleted adjustment, nothing to post).
     *
     * @return array{date: string, keep_date: bool, description: string, reference: ?string, lines: array<int, array<string, mixed>>}|null
     */
    public function expected(string $type, int $id): ?array
    {
        return match ($type) {
            'assessment' => $this->forAssessment(Assessment::query()->with(['lines', 'enrollment.student', 'enrollment.term'])->find($id)),
            'payment' => $this->forPayment(Payment::query()->with(['lines', 'student'])->find($id)),
            'fee_adjustment' => $this->forAdjustment(FeeAdjustment::query()->with(['enrollment.student', 'enrollment.term'])->find($id)),
            default => null,
        };
    }

    private function forAssessment(?Assessment $assessment): ?array
    {
        if (! $assessment || ! $assessment->enrollment || $assessment->lines->isEmpty()) {
            return null;
        }
        $studentId = $assessment->enrollment->student_id;
        $revenue = [];
        foreach ($assessment->lines as $line) {
            $key = match (true) {
                (bool) $line->counts_as_tuition || $line->category === FeeCategory::Tuition => 'tuition_revenue',
                $line->category === FeeCategory::Miscellaneous => 'misc_revenue',
                $line->category === FeeCategory::OtherCharge => 'other_charges_revenue',
                default => 'other_fees_revenue',
            };
            $revenue[$key] = round(($revenue[$key] ?? 0) + (float) $line->amount, 2);
        }
        $discount = round((float) $assessment->discount, 2);
        $receivable = round(array_sum($revenue) - $discount, 2);

        $lines = [['chart_account_id' => $this->account('ar_students'), 'debit' => $receivable, 'credit' => 0, 'student_id' => $studentId, 'memo' => $assessment->enrollment->student?->student_no]];
        if ($discount > 0) {
            $lines[] = ['chart_account_id' => $this->account('tuition_discounts'), 'debit' => $discount, 'credit' => 0, 'memo' => 'Payment scheme discount'];
        }
        foreach ($revenue as $key => $amount) {
            $lines[] = ['chart_account_id' => $this->account($key), 'debit' => 0, 'credit' => $amount];
        }
        $student = $assessment->enrollment->student;

        return [
            'date' => ($assessment->assessed_at ?? $assessment->created_at ?? now())->toDateString(),
            'keep_date' => true, // re-assessing to the same amounts doesn't re-post
            'description' => trim("Assessment {$assessment->enrollment->term?->name} - ".($student ? "{$student->student_no} {$student->full_name}" : '')),
            'reference' => 'ENR-'.$assessment->enrollment_id,
            'lines' => $lines,
        ];
    }

    private function forPayment(?Payment $payment): ?array
    {
        if (! $payment || $payment->isCancelled() || $payment->lines->isEmpty()) {
            return null;
        }
        $cash = match ($payment->method) {
            PaymentMethod::Check => 'checks_on_hand',
            PaymentMethod::Card => 'cash_in_bank',
            default => 'cash_on_hand',
        };
        $account = round((float) $payment->lines->where('kind', '!=', LineKind::Other)->sum('amount'), 2);
        $other = round((float) $payment->lines->where('kind', LineKind::Other)->sum('amount'), 2);

        return [
            'date' => $payment->paid_on->toDateString(),
            'keep_date' => false,
            'description' => trim("OR {$payment->or_no} - ".($payment->student ? "{$payment->student->student_no} {$payment->student->full_name}" : ($payment->payer ?? ''))),
            'reference' => 'OR '.$payment->or_no,
            'lines' => [
                ['chart_account_id' => $this->account($cash), 'debit' => round($account + $other, 2), 'credit' => 0, 'memo' => $payment->method?->getLabel()],
                ['chart_account_id' => $this->account('ar_students'), 'debit' => 0, 'credit' => $account, 'student_id' => $payment->student_id, 'memo' => $payment->student?->student_no],
                ['chart_account_id' => $this->account('other_school_fees_revenue'), 'debit' => 0, 'credit' => $other,
                    'memo' => $payment->lines->where('kind', LineKind::Other)->pluck('description')->unique()->implode(', ') ?: null],
            ],
        ];
    }

    private function forAdjustment(?FeeAdjustment $adjustment): ?array
    {
        $amount = round((float) ($adjustment?->amount ?? 0), 2);
        if (! $adjustment || $adjustment->trashed() || ! $adjustment->enrollment || $amount <= 0) {
            return null;
        }
        $studentId = $adjustment->enrollment->student_id;
        $receivable = ['chart_account_id' => $this->account('ar_students'), 'student_id' => $studentId, 'memo' => $adjustment->enrollment->student?->student_no];
        [$debit, $credit] = match ($adjustment->type) {
            AdjustmentType::Discount => [['chart_account_id' => $this->account('discounts_granted')], $receivable],
            AdjustmentType::Scholarship => [['chart_account_id' => $this->account('scholarships_granted')], $receivable],
            AdjustmentType::Charge => [$receivable, ['chart_account_id' => $this->account('other_income')]],
            AdjustmentType::Refund => [$receivable, ['chart_account_id' => $this->account('cash_on_hand')]],
            AdjustmentType::OldBalance => [$receivable, ['chart_account_id' => $this->account('retained_earnings')]],
        };
        $student = $adjustment->enrollment->student;

        return [
            'date' => ($adjustment->adjusted_on ?? $adjustment->created_at ?? now())->toDateString(),
            'keep_date' => false,
            'description' => trim("{$adjustment->type->getLabel()}: {$adjustment->description} - ".($student ? "{$student->student_no} {$student->full_name}" : '')),
            'reference' => 'ENR-'.$adjustment->enrollment_id,
            'lines' => [[...$debit, 'debit' => $amount, 'credit' => 0], [...$credit, 'debit' => 0, 'credit' => $amount]],
        ];
    }

    public function account(string $systemKey): int
    {
        return $this->accounts[$systemKey] ??= ChartAccount::query()->where('system_key', $systemKey)->value('id')
            ?? throw new RuntimeException("The chart of accounts has no account for {$systemKey}.");
    }
}
