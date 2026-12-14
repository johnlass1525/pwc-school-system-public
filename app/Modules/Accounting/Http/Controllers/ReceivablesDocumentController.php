<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Filament\Pages\Receivables\PromissoryNoteMonitoring;
use App\Modules\Accounting\Filament\Pages\Receivables\ReceivablesSummary;
use App\Modules\Accounting\Filament\Pages\Receivables\StatementsOfAccount;
use App\Modules\Accounting\Filament\Pages\Receivables\StudentsWithBalances;
use App\Modules\Accounting\Services\ReceivablesService;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\DocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Receivables printouts: summary, students with balances, statements of account, promissory note monitoring. */
class ReceivablesDocumentController extends Controller
{
    public function __construct(private DocumentService $documents, private ReceivablesService $receivables) {}

    public function summary(): Response
    {
        abort_unless(ReceivablesSummary::canAccess(), 403);

        return $this->pdf('accounting::pdf.receivables.summary', ReceivablesService::summaryReport($this->filters()), 'landscape')
            ->stream('receivables-summary-'.today()->toDateString().'.pdf');
    }

    public function balances(): Response
    {
        abort_unless(StudentsWithBalances::canAccess(), 403);

        return $this->pdf('accounting::pdf.receivables.balances', ReceivablesService::balancesReport($this->filters()), 'landscape')
            ->stream('students-with-balances-'.today()->toDateString().'.pdf');
    }

    /** Statements of account of all accounts matching the filters, one page each. */
    public function statements(): Response
    {
        abort_unless(StatementsOfAccount::canAccess(), 403);
        $accounts = $this->receivables->accounts($this->filters());

        return $this->pdf('accounting::pdf.receivables.statements', [
            'statements' => $accounts->map(fn (array $account) => $this->receivables->statement($account)),
        ])->stream('statements-of-account-'.today()->toDateString().'.pdf');
    }

    /** One term account's statement of account. */
    public function statement(Enrollment $enrollment): Response
    {
        abort_unless(StatementsOfAccount::canAccess(), 403);
        $account = $this->receivables->accounts(['student_id' => $enrollment->student_id, 'term_id' => $enrollment->term_id])
            ->firstWhere(fn (array $row) => $row['enrollment']->id === $enrollment->id);
        abort_if($account === null, 404);

        return $this->pdf('accounting::pdf.receivables.statements', ['statements' => collect([$this->receivables->statement($account)])])
            ->stream(Str::slug("statement-of-account-{$enrollment->student->student_no}").'.pdf');
    }

    public function promissoryNotes(): Response
    {
        abort_unless(PromissoryNoteMonitoring::canAccess(), 403);

        return $this->pdf('accounting::pdf.receivables.promissory-notes', ReceivablesService::promissoryReport($this->filters()), 'landscape')
            ->stream('promissory-note-monitoring-'.today()->toDateString().'.pdf');
    }

    /** @return array<string, int|string|bool> */
    private function filters(): array
    {
        return ReceivablesService::filtersFrom(request()->query());
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data, string $orientation = 'portrait'): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView($view, [...$data, 'school' => $this->documents->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper(config('school.paper', 'letter'), $orientation);
    }
}
