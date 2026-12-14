<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\AccountType;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalLine;
use Illuminate\Support\Collection;

/**
 * Reports from the general journal: General Ledger, Trial Balance, Income Statement and Balance Sheet. Balances are
 * on each account's normal side (contra accounts subtract). The books aren't closed yearly yet, so the Balance Sheet
 * shows the net income of every period up to its date as "Net income to date" under equity.
 */
class FinancialReportService
{
    /** @return Collection<int, array{debit: float, credit: float}> chart account id => totals of posted lines in the range */
    public function totals(?string $from, ?string $to): Collection
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereNull('journal_entries.deleted_at')
            ->when($from, fn ($q) => $q->whereDate('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('journal_entries.entry_date', '<=', $to))
            ->groupBy('journal_lines.chart_account_id')
            ->selectRaw('journal_lines.chart_account_id, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->chart_account_id => ['debit' => round((float) $r->debit, 2), 'credit' => round((float) $r->credit, 2)]]);
    }

    /** @return Collection<int, ChartAccount> */
    private function accounts(): Collection
    {
        return ChartAccount::withTrashed()->orderBy('code')->get();
    }

    /**
     * Debit / credit balance of every account with activity up to the date (and the active ones), totals equal.
     *
     * @return array{rows: Collection<int, array{account: ChartAccount, debit: float, credit: float}>, debit: float, credit: float}
     */
    public function trialBalance(string $asOf): array
    {
        $totals = $this->totals(null, $asOf);
        $rows = $this->accounts()
            ->filter(fn (ChartAccount $a) => $totals->has($a->id))
            ->map(function (ChartAccount $a) use ($totals) {
                $net = round($totals[$a->id]['debit'] - $totals[$a->id]['credit'], 2);

                return ['account' => $a, 'debit' => max($net, 0), 'credit' => max(-$net, 0)];
            })
            ->filter(fn (array $r) => $r['debit'] != 0 || $r['credit'] != 0)
            ->values();

        return ['rows' => $rows, 'debit' => round($rows->sum('debit'), 2), 'credit' => round($rows->sum('credit'), 2)];
    }

    /**
     * One account's entries in the range with the opening balance and a running balance (normal side).
     *
     * @return array{account: ChartAccount, opening: float, rows: Collection<int, array<string, mixed>>, debit: float, credit: float, closing: float}
     */
    public function generalLedger(ChartAccount $account, string $from, string $to): array
    {
        $before = $this->totals(null, date('Y-m-d', strtotime($from.' -1 day')))->get($account->id, ['debit' => 0, 'credit' => 0]);
        $opening = $account->balanceFrom($before['debit'], $before['credit']);
        $balance = $opening;
        $lines = JournalLine::query()->with(['entry', 'student'])
            ->where('chart_account_id', $account->id)
            ->whereHas('entry', fn ($q) => $q->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))
            ->get()
            ->sortBy(fn (JournalLine $l) => [$l->entry->entry_date->toDateString(), $l->entry->entry_no, $l->id])
            ->values();
        $rows = $lines->map(function (JournalLine $l) use ($account, &$balance) {
            $balance = round($balance + $account->balanceFrom((float) $l->debit, (float) $l->credit), 2);

            return [
                'date' => $l->entry->entry_date, 'entry_no' => $l->entry->entry_no, 'entry_id' => $l->entry->id,
                'description' => $l->entry->description, 'reference' => $l->entry->reference, 'memo' => $l->memo,
                'debit' => (float) $l->debit, 'credit' => (float) $l->credit, 'balance' => $balance,
            ];
        });

        return [
            'account' => $account, 'opening' => $opening, 'rows' => $rows,
            'debit' => round($rows->sum('debit'), 2), 'credit' => round($rows->sum('credit'), 2), 'closing' => $balance,
        ];
    }

    /**
     * Revenues (less discounts and scholarships) and expenses for the period, and the net income.
     *
     * @return array{revenue: Collection<int, array{account: ChartAccount, amount: float}>, expense: Collection<int, array{account: ChartAccount, amount: float}>, total_revenue: float, total_expense: float, net_income: float}
     */
    public function incomeStatement(string $from, string $to): array
    {
        $revenue = $this->section(AccountType::Revenue, $this->totals($from, $to));
        $expense = $this->section(AccountType::Expense, $this->totals($from, $to));
        $totalRevenue = round($revenue->sum('signed'), 2);
        $totalExpense = round($expense->sum('signed'), 2);

        return [
            'revenue' => $revenue, 'expense' => $expense,
            'total_revenue' => $totalRevenue, 'total_expense' => $totalExpense, 'net_income' => round($totalRevenue - $totalExpense, 2),
        ];
    }

    /**
     * Assets, liabilities and equity at the date; equity includes the net income to date.
     *
     * @return array{asset: Collection, liability: Collection, equity: Collection, total_asset: float, total_liability: float, net_income: float, total_equity: float, balanced: bool}
     */
    public function balanceSheet(string $asOf): array
    {
        $totals = $this->totals(null, $asOf);
        $asset = $this->section(AccountType::Asset, $totals);
        $liability = $this->section(AccountType::Liability, $totals);
        $equity = $this->section(AccountType::Equity, $totals);
        $income = $this->section(AccountType::Revenue, $totals)->sum('signed') - $this->section(AccountType::Expense, $totals)->sum('signed');
        $totalAsset = round($asset->sum('signed'), 2);
        $totalLiability = round($liability->sum('signed'), 2);
        $totalEquity = round($equity->sum('signed') + $income, 2);

        return [
            'asset' => $asset, 'liability' => $liability, 'equity' => $equity,
            'total_asset' => $totalAsset, 'total_liability' => $totalLiability, 'net_income' => round($income, 2), 'total_equity' => $totalEquity,
            'balanced' => round($totalAsset - $totalLiability - $totalEquity, 2) == 0,
        ];
    }

    /**
     * Accounts of a type with a balance: amount on the account's own normal side, signed = what it adds to the type's
     * total (a contra account subtracts).
     *
     * @return Collection<int, array{account: ChartAccount, amount: float, signed: float}>
     */
    private function section(AccountType $type, Collection $totals): Collection
    {
        return $this->accounts()
            ->filter(fn (ChartAccount $a) => $a->type === $type && $totals->has($a->id))
            ->map(function (ChartAccount $a) use ($totals, $type) {
                $amount = $a->balanceFrom($totals[$a->id]['debit'], $totals[$a->id]['credit']);

                return ['account' => $a, 'amount' => $amount, 'signed' => $a->isDebitNormal() === $type->isDebitNormal() ? $amount : -$amount];
            })
            ->filter(fn (array $r) => $r['amount'] != 0)
            ->values();
    }
}
