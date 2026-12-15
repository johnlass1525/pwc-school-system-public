<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\LoanPayment;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayItemSkip;
use App\Modules\Payroll\Models\PayrollLine;
use Illuminate\Support\Collection;

/**
 * Loan balances of all personnel (Payroll > Loan Balances): each loan pay item with what was deducted in posted
 * payroll, its balance and status, and its history (each posted deduction with the balance after it, and skipped
 * cut-offs).
 */
class LoanReportService
{
    public const STATUSES = ['all' => 'All loans', 'active' => 'Active (with a balance)', 'paused' => 'Paused', 'paid' => 'Paid', 'removed' => 'Removed'];

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, totals: array{loan: float, deducted: float, balance: float}}
     */
    public function report(?int $employeeId = null, string $status = 'all'): array
    {
        $loans = PayItem::query()->withTrashed()->with(['employee', 'skips', 'payments'])
            ->where('kind', 'deduction')->whereNotNull('loan_amount')
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->get();
        $lines = PayrollLine::query()->with('run')
            ->whereIn('employee_id', $loans->pluck('employee_id')->unique())
            ->whereHas('run', fn ($q) => $q->where('type', 'regular')->where('status', 'posted'))
            ->get()->groupBy('employee_id');

        $rows = $loans->map(fn (PayItem $loan) => $this->row($loan, $lines->get($loan->employee_id, collect())))
            ->when($status !== 'all', fn (Collection $rows) => $rows->where('status', $status))
            ->sortBy([['name', 'asc'], ['loan_name', 'asc'], ['id', 'asc']])->values();

        return [
            'rows' => $rows,
            'totals' => [
                'loan' => round((float) $rows->sum('loan'), 2),
                'deducted' => round((float) $rows->sum('deducted'), 2),
                'balance' => round((float) $rows->sum('balance'), 2),
            ],
        ];
    }

    /**
     * @param  Collection<int, PayrollLine>  $lines  the employee's posted regular payroll lines
     * @return array<string, mixed>
     */
    private function row(PayItem $loan, Collection $lines): array
    {
        $loanAmount = round((float) $loan->loan_amount, 2);
        $events = $lines->flatMap(fn (PayrollLine $line) => collect($line->details['deductions'] ?? [])
            ->where('pay_item_id', $loan->id)
            ->map(fn (array $d) => [
                'sort' => self::sortKey($line->run->period_year, $line->run->period_month, $line->run->cutoff),
                'cutoff' => PayItem::cutoffLabel($line->run->period_year, $line->run->period_month, $line->run->cutoff),
                'pay_date' => $line->run->pay_date?->format('M j, Y'),
                'amount' => round((float) $d['amount'], 2),
                'note' => match ($d['payment'] ?? null) {
                    'full' => 'Full payment through payroll',
                    'advance' => 'Advance payment through payroll',
                    default => null,
                },
            ]))
            ->merge($loan->payments->map(fn (LoanPayment $p) => $p->isCash() ? [
                'sort' => $p->paid_on?->format('Ymd').'1',
                'cutoff' => $p->paid_on?->format('F j, Y'),
                'pay_date' => $p->paid_on?->format('M j, Y'),
                'amount' => round((float) $p->amount, 2),
                'note' => $p->label().(filled($p->remarks) ? ": {$p->remarks}" : ''),
            ] : null)->filter())
            ->merge($loan->payments->filter(fn (LoanPayment $p) => ! $p->isCash() && ! $lines->contains(fn (PayrollLine $l) => $l->run->period_year === $p->period_year
                && $l->run->period_month === $p->period_month && $l->run->cutoff === $p->cutoff))
                ->map(fn (LoanPayment $p) => [
                    'sort' => self::sortKey($p->period_year, $p->period_month, $p->cutoff),
                    'cutoff' => PayItem::cutoffLabel($p->period_year, $p->period_month, $p->cutoff),
                    'pay_date' => null,
                    'amount' => null,
                    'note' => 'Set: '.$p->label(),
                ]))
            ->merge($loan->skips->map(fn (PayItemSkip $s) => [
                'sort' => self::sortKey($s->period_year, $s->period_month, $s->cutoff),
                'cutoff' => $s->label(),
                'pay_date' => null,
                'amount' => null,
                'note' => 'Skipped'.(filled($s->reason) ? ": {$s->reason}" : ''),
            ]))
            ->sortBy('sort')->values();

        $running = $loanAmount;
        $history = $events->map(function (array $e) use (&$running) {
            if ($e['amount'] !== null) {
                $running = round($running - $e['amount'], 2);
            }

            return [...$e, 'balance' => $e['amount'] !== null ? max(0.0, $running) : null];
        })->all();
        $deducted = round($events->sum('amount'), 2);
        $balance = max(0.0, round($loanAmount - $deducted, 2));

        return [
            'id' => $loan->id,
            'name' => $loan->employee?->full_name ?? '-',
            'employee_no' => $loan->employee?->employee_no,
            'loan_name' => $loan->name,
            'loan' => $loanAmount,
            'per_cutoff' => round((float) $loan->amount, 2),
            'cutoff' => PayItem::CUTOFFS[$loan->cutoff] ?? $loan->cutoff,
            'starts_on' => $loan->starts_on?->format('M j, Y'),
            'deducted' => $deducted,
            'deductions' => $events->whereNotNull('amount')->count(),
            'balance' => $balance,
            'remaining' => $balance > 0 && (float) $loan->amount > 0 ? (int) ceil(round($balance / (float) $loan->amount, 6)) : 0,
            'status' => match (true) {
                $loan->trashed() => 'removed',
                $balance <= 0 => 'paid',
                $loan->paused => 'paused',
                default => 'active',
            },
            'history' => $history,
        ];
    }

    /** Orders cut-offs by their last day, next to payments outside payroll by date. */
    private static function sortKey(int $year, int $month, int $cutoff): string
    {
        return sprintf('%04d%02d%02d0', $year, $month, $cutoff === 1 ? 15 : 31);
    }
}
