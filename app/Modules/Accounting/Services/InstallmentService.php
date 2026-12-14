<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\AssessmentInstallment;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Installment Fees (Payment menu): a term account's installment schedule with what is still unpaid. Payments and
 * discounts are applied to the installments in order (downpayment first); added charges (fee adjustments) are
 * one more row. The remaining amounts add up to the account balance.
 */
class InstallmentService
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * Assessed term accounts that still have a balance, oldest first, each with its schedule.
     *
     * @return Collection<int, array{account: array<string, mixed>, rows: array<int, array<string, mixed>>, due_now: float}>
     */
    public function openAccounts(Student $student): Collection
    {
        return $this->ledger->accounts($student)
            ->filter(fn (array $a) => $a['balance'] > 0 && $a['enrollment']->assessment !== null)
            ->map(fn (array $a) => ['account' => $a, ...$this->schedule($a)])
            ->values();
    }

    /**
     * @param  array{enrollment: Enrollment, assessed: float, adjustments: float, paid: float, balance: float}  $account
     * @return array{rows: array<int, array{label: string, due_on: ?CarbonInterface, amount: float, paid: float, remaining: float, status: string}>, due_now: float}
     */
    public function schedule(array $account): array
    {
        $assessment = $account['enrollment']->assessment;
        // Reports load the installments of many accounts at once; a single account queries them.
        $installments = match (true) {
            $assessment === null => collect(),
            $assessment->relationLoaded('installments') => $assessment->installments->sortBy('sequence')->values(),
            default => $assessment->installments()->orderBy('sequence')->get(),
        };
        $steps = $installments->map(fn (AssessmentInstallment $i) => ['label' => $i->label, 'due_on' => $i->due_on, 'amount' => (float) $i->amount])->all();
        // An old balance (old-record term, nothing assessed) is due since the end of that term / school year.
        $old = $account['enrollment']->is_old_record && $assessment === null;
        if ($steps === [] && ! $old) {
            $steps[] = ['label' => 'Full payment', 'due_on' => null, 'amount' => (float) $account['assessed']];
        }
        if ($account['adjustments'] > 0) {
            $term = $account['enrollment']->term;
            $steps[] = $old
                ? ['label' => 'Old balance', 'due_on' => $term?->ends_on ?? $term?->schoolYear?->ends_on, 'amount' => (float) $account['adjustments']]
                : ['label' => 'Added charges', 'due_on' => null, 'amount' => (float) $account['adjustments']];
        }

        // What the student has paid, plus discounts given after the assessment, covers the installments in order.
        $credit = round($account['paid'] + max(0, -$account['adjustments']), 2);
        $rows = [];
        foreach ($steps as $step) {
            $applied = round(min($credit, $step['amount']), 2);
            $credit = round($credit - $applied, 2);
            $remaining = round($step['amount'] - $applied, 2);
            $rows[] = [
                ...$step,
                'paid' => $applied,
                'remaining' => $remaining,
                'status' => match (true) {
                    $remaining <= 0 => 'Paid',
                    $step['due_on'] === null || ! $step['due_on']->isFuture() => 'Due',
                    default => 'Not yet due',
                },
            ];
        }

        $dueNow = round(collect($rows)->where('status', 'Due')->sum('remaining'), 2);
        if ($dueNow <= 0) {
            $dueNow = (float) (collect($rows)->firstWhere('status', 'Not yet due')['remaining'] ?? 0);
        }

        return ['rows' => $rows, 'due_now' => min($dueNow, (float) $account['balance'])];
    }
}
