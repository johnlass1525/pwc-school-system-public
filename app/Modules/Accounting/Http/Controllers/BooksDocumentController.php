<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Enums\AccountType;
use App\Modules\Accounting\Filament\Pages\Books\BalanceSheet;
use App\Modules\Accounting\Filament\Pages\Books\GeneralLedger;
use App\Modules\Accounting\Filament\Pages\Books\IncomeStatement;
use App\Modules\Accounting\Filament\Pages\Books\TrialBalance;
use App\Modules\Accounting\Filament\Resources\ChartAccounts\ChartAccountResource;
use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Registrar\Services\DocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/** Accounting menu printouts (PDF): chart of accounts, general journal, journal voucher, ledger and statements. */
class BooksDocumentController extends Controller
{
    public function __construct(private DocumentService $documents, private FinancialReportService $reports) {}

    public function chart(): Response
    {
        abort_unless(ChartAccountResource::canAccess(), 403);
        $balances = $this->reports->totals(null, today()->toDateString())
            ->map(fn (array $t, int $id) => ChartAccount::query()->find($id)?->balanceFrom($t['debit'], $t['credit']))
            ->filter(fn ($balance) => $balance !== null && $balance != 0);

        return $this->pdf('chart-of-accounts', [
            'accounts' => ChartAccount::query()->with('parent')->orderBy('code')->get()
                ->sortBy(fn (ChartAccount $a) => [array_search($a->type, AccountType::cases(), true), $a->code])->values(),
            'balances' => $balances,
        ])->stream('chart-of-accounts.pdf');
    }

    public function journal(): Response
    {
        abort_unless(JournalEntryResource::canAccess(), 403);
        [$from, $to] = $this->period(today()->startOfMonth()->toDateString());
        $entries = JournalEntry::query()->with(['lines.account', 'lines.student'])
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->orderBy('entry_date')->orderBy('entry_no')->get();
        $lines = $entries->flatMap->lines;

        return $this->pdf('journal', [
            'entries' => $entries, 'from' => $from, 'to' => $to,
            'debit' => round((float) $lines->sum('debit'), 2), 'credit' => round((float) $lines->sum('credit'), 2),
        ])->stream("general-journal-{$from}-{$to}.pdf");
    }

    public function voucher(JournalEntry $entry): Response
    {
        abort_unless(JournalEntryResource::canAccess(), 403);

        return $this->pdf('journal-voucher', ['entry' => $entry->load(['lines.account', 'lines.student', 'poster', 'reverses', 'reversedBy'])])
            ->stream("journal-voucher-{$entry->entry_no}.pdf");
    }

    public function ledger(): Response
    {
        abort_unless(GeneralLedger::canAccess(), 403);
        $account = ChartAccount::query()->findOrFail(request()->integer('account'));
        [$from, $to] = $this->period(today()->startOfMonth()->toDateString());

        return $this->pdf('general-ledger', ['ledger' => $this->reports->generalLedger($account, $from, $to), 'from' => $from, 'to' => $to])
            ->stream("general-ledger-{$account->code}-{$from}-{$to}.pdf");
    }

    public function trialBalance(): Response
    {
        abort_unless(TrialBalance::canAccess(), 403);
        $asOf = $this->date('as_of', today()->toDateString());

        return $this->pdf('trial-balance', ['asOf' => $asOf, 'trial' => $this->reports->trialBalance($asOf)])->stream("trial-balance-{$asOf}.pdf");
    }

    public function incomeStatement(): Response
    {
        abort_unless(IncomeStatement::canAccess(), 403);
        [$from, $to] = $this->period(today()->startOfYear()->toDateString());

        return $this->pdf('income-statement', ['from' => $from, 'to' => $to, 'income' => $this->reports->incomeStatement($from, $to)])
            ->stream("income-statement-{$from}-{$to}.pdf");
    }

    public function balanceSheet(): Response
    {
        abort_unless(BalanceSheet::canAccess(), 403);
        $asOf = $this->date('as_of', today()->toDateString());

        return $this->pdf('balance-sheet', ['asOf' => $asOf, 'sheet' => $this->reports->balanceSheet($asOf)])->stream("balance-sheet-{$asOf}.pdf");
    }

    /** @return array{0: string, 1: string} from and to of the query (to defaults to today), in order */
    private function period(string $defaultFrom): array
    {
        $from = $this->date('from', $defaultFrom);
        $to = $this->date('to', today()->toDateString());

        return [min($from, $to), max($from, $to)];
    }

    private function date(string $key, string $default): string
    {
        return rescue(fn () => request()->date($key)?->toDateString(), null, false) ?? $default;
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView("accounting::pdf.books.{$view}", [...$data, 'school' => $this->documents->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper(config('school.paper', 'letter'), 'portrait');
    }
}
