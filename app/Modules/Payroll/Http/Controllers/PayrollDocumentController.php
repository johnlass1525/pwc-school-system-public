<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Exports\BankFileExport;
use App\Modules\Payroll\Exports\BankFileWorkbook;
use App\Modules\Payroll\Exports\PayHistoryExport;
use App\Modules\Payroll\Exports\ThirteenthMonthExport;
use App\Modules\Payroll\Filament\Pages\LoanBalances;
use App\Modules\Payroll\Filament\Pages\MyPayslips;
use App\Modules\Payroll\Filament\Pages\PayHistory;
use App\Modules\Payroll\Filament\Pages\RemittanceReports;
use App\Modules\Payroll\Filament\Pages\ThirteenthMonthReport;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\BankFileService;
use App\Modules\Payroll\Services\LoanReportService;
use App\Modules\Payroll\Services\RemittanceService;
use App\Modules\Payroll\Services\ThirteenthMonthReportService;
use App\Modules\Registrar\Services\DocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** Payroll printouts: payslip, all payslips and register of a run, the monthly remittance reports, loan balances and pay history. */
class PayrollDocumentController extends Controller
{
    public function __construct(private DocumentService $documents) {}

    /** Payroll staff: any payslip; an employee (My Payslips): their own, once the payroll is posted. */
    public function payslip(PayrollLine $line): Response
    {
        $line->load(['employee.position', 'employee.department', 'run']);
        $own = MyPayslips::canAccess() && $line->employee->user_id !== null && $line->employee->user_id === auth()->id() && $line->run->isPosted();
        abort_unless(PayrollRunResource::canAccess() || $own, 403);

        return $this->pdf('payroll::pdf.payslips', ['run' => $line->run, 'lines' => collect([$line])], "payslip-{$line->employee->employee_no}.pdf");
    }

    public function payslips(PayrollRun $run): Response
    {
        abort_unless(PayrollRunResource::canAccess(), 403);

        return $this->pdf('payroll::pdf.payslips', ['run' => $run, 'lines' => $this->lines($run)], "payslips-{$run->period_year}-{$run->period_month}-{$run->cutoff}.pdf");
    }

    public function register(PayrollRun $run): Response
    {
        abort_unless(PayrollRunResource::canAccess(), 403);

        return $this->pdf('payroll::pdf.register', ['run' => $run, 'lines' => $this->lines($run)], "payroll-register-{$run->period_year}-{$run->period_month}-{$run->cutoff}.pdf", 'landscape');
    }

    /** Bank payroll file of a posted run: Excel (credits + summary sheet) or CSV (credits only). Logged. */
    public function bankFile(Request $request, PayrollRun $run, BankFileService $bank): Response
    {
        abort_unless(PayrollRunResource::canAccess(), 403);
        abort_unless($run->isPosted(), 404);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $file = $bank->build($run);
        $bank->logExport($run, $format, $file, $request->user());
        $name = 'bank-payroll-'.($run->isThirteenthMonth() ? "{$run->period_year}-13th-month-".($run->cutoff === 1 ? '1st' : '2nd').'-half' : "{$run->period_year}-".str_pad((string) $run->period_month, 2, '0', STR_PAD_LEFT)."-{$run->cutoff}");

        return $format === 'csv'
            ? Excel::download(new BankFileExport($file['credits']), "{$name}.csv", ExcelFormat::CSV, ['Content-Type' => 'text/csv'])
            : Excel::download(new BankFileWorkbook($run, $file), "{$name}.xlsx");
    }

    public function remittance(Request $request): Response
    {
        abort_unless(PageAccess::allows(RemittanceReports::class) && $request->user()?->can('payroll.view'), 403);
        $report = app(RemittanceService::class)->report((string) $request->query('type', 'sss'), (int) $request->query('year', now()->year), (int) $request->query('month', now()->month));

        return $this->pdf('payroll::pdf.remittance', ['report' => $report], 'remittance.pdf');
    }

    /** Loan balances of all personnel (or one employee), with the history of each loan unless history=0. */
    public function loans(Request $request): Response
    {
        abort_unless(LoanBalances::canAccess(), 403);
        $employeeId = $request->integer('employee_id') ?: null;
        $status = (string) $request->query('status', 'all');
        $status = array_key_exists($status, LoanReportService::STATUSES) ? $status : 'all';
        $employee = $employeeId ? Employee::query()->find($employeeId) : null;
        $filterLabel = ($employee ? $employee->full_name : 'All personnel').' · '.LoanReportService::STATUSES[$status];

        return $this->pdf('payroll::pdf.loan-balances', [
            'report' => app(LoanReportService::class)->report($employeeId, $status),
            'history' => $request->query('history', '1') !== '0',
            'filterLabel' => $filterLabel,
        ], 'loan-balances.pdf', 'landscape');
    }

    /** Pay history: earnings and deductions over a range of months, by employee (or all) or by item. */
    public function payHistory(Request $request): Response
    {
        abort_unless(PayHistory::canAccess(), 403);

        return $this->pdf('payroll::pdf.pay-history', PayHistory::reportData($this->payHistoryFilters($request)), 'pay-history.pdf', 'landscape');
    }

    /** Pay history in Excel, with the same filters. */
    public function payHistoryExcel(Request $request): Response
    {
        abort_unless(PayHistory::canAccess(), 403);
        $filters = $this->payHistoryFilters($request);
        $data = PayHistory::reportData($filters);

        return Excel::download(new PayHistoryExport($data['view'], $data['report']), "pay-history-{$filters['from']}-to-{$filters['to']}.xlsx");
    }

    /** 13th Month Pay report of a year (PDF). */
    public function thirteenthMonth(Request $request): Response
    {
        abort_unless(ThirteenthMonthReport::canAccess(), 403);

        return $this->pdf('payroll::pdf.thirteenth-month', ['report' => $this->thirteenthMonthReport($request)], 'thirteenth-month.pdf', 'landscape');
    }

    /** 13th Month Pay report of a year in Excel. */
    public function thirteenthMonthExcel(Request $request): Response
    {
        abort_unless(ThirteenthMonthReport::canAccess(), 403);
        $report = $this->thirteenthMonthReport($request);

        return Excel::download(new ThirteenthMonthExport($report), "thirteenth-month-{$report['year']}.xlsx");
    }

    /** @return array<string, mixed> */
    private function thirteenthMonthReport(Request $request): array
    {
        $year = $request->integer('year', now()->year);

        return app(ThirteenthMonthReportService::class)->report($year >= 2000 && $year <= 2100 ? $year : now()->year);
    }

    /** @return array{view: string, from: string, to: string, employee_id: int|null, item: string|null} */
    private function payHistoryFilters(Request $request): array
    {
        return [
            'view' => $request->query('view') === 'item' ? 'item' : 'employee',
            'from' => (string) $request->query('from', PayHistory::defaultFrom()),
            'to' => (string) $request->query('to', today()->format('Y-m')),
            'employee_id' => $request->integer('employee_id') ?: null,
            'item' => filled($request->query('item')) ? (string) $request->query('item') : null,
        ];
    }

    /** @return Collection<int, PayrollLine> */
    private function lines(PayrollRun $run): Collection
    {
        return $run->lines()->with(['employee.position', 'employee.department'])->get()
            ->sortBy(fn (PayrollLine $l) => [mb_strtoupper($l->employee->last_name), mb_strtoupper($l->employee->first_name)])->values();
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data, string $filename, string $orientation = 'portrait'): Response
    {
        return Pdf::loadView($view, [...$data, 'school' => $this->documents->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper(config('school.paper', 'letter'), $orientation)
            ->stream($filename);
    }
}
