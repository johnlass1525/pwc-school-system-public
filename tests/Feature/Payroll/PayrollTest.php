<?php

namespace Tests\Feature\Payroll;

use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Services\AttendanceService;
use App\Modules\Payroll\Exports\ThirteenthMonthExport;
use App\Modules\Payroll\Filament\Pages\LoanBalances;
use App\Modules\Payroll\Filament\Pages\MyPayslips;
use App\Modules\Payroll\Filament\Pages\PayHistory;
use App\Modules\Payroll\Filament\Pages\PayrollRunReports;
use App\Modules\Payroll\Filament\Pages\PayrollSetup;
use App\Modules\Payroll\Filament\Pages\RemittanceReports;
use App\Modules\Payroll\Filament\Pages\ThirteenthMonthReport;
use App\Modules\Payroll\Filament\Resources\Overtimes\OvertimeResource;
use App\Modules\Payroll\Filament\Resources\Overtimes\Pages\ManageOvertimes;
use App\Modules\Payroll\Filament\Resources\PayItems\Pages\ManagePayItems;
use App\Modules\Payroll\Filament\Resources\PayItems\PayItemResource;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\RelationManagers\LinesRelationManager;
use App\Modules\Payroll\Models\LoanPayment;
use App\Modules\Payroll\Models\Overtime;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayItemSkip;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRate;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\BankFileService;
use App\Modules\Payroll\Services\ContributionService;
use App\Modules\Payroll\Services\LoanCapService;
use App\Modules\Payroll\Services\LoanReportService;
use App\Modules\Payroll\Services\PayHistoryService;
use App\Modules\Payroll\Services\PayrollRateService;
use App\Modules\Payroll\Services\PayrollService;
use App\Modules\Payroll\Services\PayslipLayout;
use App\Modules\Payroll\Services\RemittanceService;
use App\Modules\Payroll\Services\ThirteenthMonthReportService;
use App\Modules\Registrar\Services\DocumentService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\HR\HrTestCase;

/** Semi-monthly payroll: computation, contributions, tax, posting to the books, reports and access. */
class PayrollTest extends HrTestCase
{
    private Employee $ana;

    private Employee $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = $this->hire(['last_name' => 'Santos', 'first_name' => 'Ana']);
        $this->ana->update(['sss_no' => '34-1234567-8']);
        $this->ben = $this->hire(['last_name' => 'Reyes', 'first_name' => 'Ben'], ['pay_basis' => PayBasis::Hourly, 'rate' => 350]);

        app(AttendanceService::class)->record($this->ana, '2026-12-01', '08:30', '18:00'); // 30 minutes late
        app(AttendanceService::class)->record($this->ben, '2026-12-03', '08:00', '12:00');
        LeaveRequest::query()->create(['employee_id' => $this->ana->id, 'leave_type_id' => $this->leaveType('LWOP')->id, 'starts_on' => '2026-12-02',
            'ends_on' => '2026-12-02', 'half_day' => false, 'days' => 1, 'reason' => 'Personal', 'status' => LeaveStatus::Approved]);
        PayItem::query()->create(['employee_id' => $this->ana->id, 'kind' => 'earning', 'name' => 'Rice allowance', 'amount' => 1000, 'taxable' => false, 'cutoff' => 'both']);
        PayItem::query()->create(['employee_id' => $this->ana->id, 'kind' => 'deduction', 'name' => 'SSS loan', 'amount' => 500, 'cutoff' => 'second']);
    }

    public function test_contributions_and_tax_tables(): void
    {
        $c = app(ContributionService::class);
        $this->assertSame(['msc' => 25000.0, 'ee' => 1250.0, 'er' => 2500.0, 'ec' => 30.0], $c->sss(25000));
        $this->assertSame([5000.0, 35000.0, 5500.0, 10.0], [$c->sss(3000)['msc'], $c->sss(90000)['msc'], $c->sss(5250)['msc'], $c->sss(14000)['ec']]);
        $this->assertSame(['base' => 10000.0, 'ee' => 250.0, 'er' => 250.0], $c->philhealth(8000));
        $this->assertSame(['base' => 10000.0, 'ee' => 200.0, 'er' => 200.0], $c->pagibig(25000));
        $this->assertSame([0.0, 1.2, 937.5, 4270.7], [$c->withholdingTax(10417), $c->withholdingTax(10425), $c->withholdingTax(16667), $c->withholdingTax(33333)]);
    }

    public function test_semi_monthly_payroll_is_computed_posted_reopened_and_reported(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);

        // 1st cut-off: half the monthly rate, less 30 minutes late and a day without pay; no contributions yet.
        $first = $service->generate(2026, 12, 1);
        $this->assertSame(['2026-12-01', '2026-12-15', '2026-12-15'], [$first->period_from->toDateString(), $first->period_to->toDateString(), $first->pay_date->toDateString()]);
        $ana = $first->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([12500, 1221.27, 1000, 12278.73, 0, 129.26, 0, 12149.47],
            [$ana->basic, $ana->absence_deduction, $ana->earnings, $ana->gross, $ana->sss_ee, $ana->withholding_tax, $ana->other_deductions, $ana->net]);
        $this->assertSame(['Late' => 71.84, 'Leave without pay (1 day)' => 1149.43], collect($ana->details['absences'])->pluck('amount', 'name')->all());
        $ben = $first->lines()->where('employee_id', $this->ben->id)->sole();
        $this->assertEquals(round($ben->details['dtr']['worked'] / 60 * 350, 2), (float) $ben->basic);
        $this->assertGreaterThan(0, (float) $ben->basic);

        $this->expectValidation(fn () => $service->generate(2026, 12, 1), 'already a payroll for that cut-off');

        // 2nd cut-off: contributions on the monthly rate, the loan, and tax after contributions and non-taxable pay.
        $second = $service->generate(2026, 12, 2);
        $ana2 = $second->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([12500, 13500, 1250, 2500, 30, 625, 625, 200, 200, 1.2, 500, 10923.8],
            [$ana2->basic, $ana2->gross, $ana2->sss_ee, $ana2->sss_er, $ana2->sss_ec, $ana2->philhealth_ee, $ana2->philhealth_er, $ana2->pagibig_ee, $ana2->pagibig_er,
                $ana2->withholding_tax, $ana2->other_deductions, $ana2->net]);

        // A one-off adjustment, kept on recompute.
        $service->adjust($ana2, [['kind' => 'earning', 'name' => 'Overload pay', 'amount' => 2000, 'taxable' => true]]);
        $service->recompute($second);
        $this->assertEquals(15500, (float) $ana2->refresh()->gross);

        // Posting needs payroll.post (accountant); the books entry balances and the run is locked.
        $this->actingAs($accountant = $this->userWithRole('accountant'));
        $service->post($first, $accountant);
        $service->post($second, $accountant);
        $entry = JournalEntry::query()->with('lines')->where('source_type', 'payroll_run')->where('source_id', $second->id)->sole();
        $account = fn (string $key) => ChartAccount::query()->where('system_key', $key)->value('id');
        $lines = $second->lines()->get();
        $this->assertEquals(round($lines->sum('gross'), 2), (float) $entry->lines->firstWhere('chart_account_id', $account('salaries_expense'))->debit);
        $this->assertEquals(round($lines->sum('net'), 2), (float) $entry->lines->firstWhere('chart_account_id', $account('salaries_payable'))->credit);
        $this->assertEquals(round($entry->lines->sum('debit'), 2), round($entry->lines->sum('credit'), 2));
        $this->expectValidation(fn () => $service->recompute($second->refresh()), 'posted; reopen it first');

        // Remittance: SSS of December from posted payroll.
        $sss = app(RemittanceService::class)->report('sss', 2026, 12);
        $row = $sss['rows']->firstWhere('employee_no', $this->ana->employee_no);
        $this->assertSame(['34-1234567-8', 1250.0, 2500.0, 30.0, 3780.0], [$row['id_no'], $row['ee'], $row['er'], $row['ec'], $row['total']]);
        $this->assertSame(1, $sss['rows']->count()); // Ben's few hours are below the lowest SSS bracket: no contributions

        // Reopen reverses the entry.
        $service->reopen($second->refresh(), 'Wrong overload pay', $accountant);
        $this->assertSame('draft', $second->refresh()->status);
        $this->assertTrue($entry->refresh()->isReversed());
    }

    public function test_reports_are_grouped_under_a_reports_dropdown(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $run = app(PayrollService::class)->generate(2026, 12, 1);

        // Payroll > Reports lists every payroll report.
        $response = $this->get(PayrollRunResource::getUrl())->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $items = (new \DOMXPath($document))->query('//li[@data-group-label="Payroll"]/ul/li[@data-sidebar-section="payroll-reports"]/details/ul/li/*');
        $this->assertSame(['Payroll Register and Payslips', 'Remittance Reports', 'Pay History', 'Loan Balances', '13th Month Pay'],
            collect(iterator_to_array($items))->map(fn ($item) => trim($item->textContent))->all());

        // Payroll Register and Payslips: the newest run is chosen; the bank file waits until it is posted.
        $this->get(PayrollRunReports::getUrl())->assertOk()->assertSee('December 2026, 1st cut-off (Dec 1-15) · Draft');
        Livewire::test(PayrollRunReports::class)->assertSet('data.run_id', $run->id)
            ->assertSee([route('payroll-documents.register', $run), route('payroll-documents.payslips', $run)])
            ->assertDontSee(route('payroll-documents.bank-file', $run))->assertSee('the bank file is available once the payroll is posted');
        app(PayrollService::class)->post($run, $this->userWithRole('accountant'));
        Livewire::test(PayrollRunReports::class)->assertSee('Bank file (Excel)')
            ->assertSee(route('payroll-documents.bank-file', [$run, 'format' => 'csv']))->assertDontSee('available once the payroll is posted');
        $this->get(route('payroll-documents.register', $run))->assertOk();

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(PayrollRunReports::getUrl())->assertForbidden();
    }

    public function test_screens_printouts_and_access(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        Livewire::test(ListPayrollRuns::class)
            ->callAction('generate', data: ['month' => 12, 'year' => 2026, 'cutoff' => 1])
            ->assertHasNoActionErrors();
        $run = PayrollRun::query()->sole();
        $line = PayrollLine::query()->where('employee_id', $this->ana->id)->sole();

        $this->get(PayrollRunResource::getUrl())->assertOk()->assertSee('December 2026, 1st cut-off (Dec 1-15)');
        $this->get(PayrollRunResource::getUrl('view', ['record' => $run]))->assertOk()->assertSee('Gross pay');
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewPayrollRun::class])
            ->assertSee('Santos, Ana')->assertSee('12,149.47')->assertTableActionVisible('adjust', $line)
            ->assertSee('Other income')->assertDontSee('Allowances')->assertTableColumnVisible('absence_deduction')->assertTableColumnVisible('earnings')->assertTableColumnVisible('withholding_tax')
            ->assertTableColumnHidden('sss_ee')->assertTableColumnHidden('philhealth_ee')->assertTableColumnHidden('pagibig_ee')
            ->assertTableColumnHidden('peraa_ee')->assertTableColumnHidden('other_deductions');
        $benLine = PayrollLine::query()->where('employee_id', $this->ben->id)->sole();
        foreach (['santos', 'Ana Santos', 'Santos, Ana', $this->ana->employee_no] as $search) {
            Livewire::test(LinesRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewPayrollRun::class])
                ->searchTable($search)->assertCanSeeTableRecords([$line])->assertCanNotSeeTableRecords([$benLine]);
        }
        $second = app(PayrollService::class)->generate(2026, 12, 2);
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $second, 'pageClass' => ViewPayrollRun::class])
            ->assertTableColumnVisible('sss_ee')->assertTableColumnVisible('pagibig_ee')->assertTableColumnVisible('other_deductions')
            ->assertTableColumnHidden('peraa_ee');
        $this->assertStringNotContainsString('<th class="r">PhilHealth</th>', view('payroll::pdf.register', ['run' => $run, 'school' => app(DocumentService::class)->school(), 'lines' => $run->lines()->with('employee')->get()])->render());
        $second->lines()->delete();
        $second->forceDelete();
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertActionVisible('recompute')->assertActionHidden('post');

        // Recompute opens the page again, so the totals and the register show the new figures.
        PayItem::query()->where('name', 'Rice allowance')->update(['amount' => 1500]);
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->callAction('recompute')
            ->assertNotified('Payroll recomputed')->assertRedirect(PayrollRunResource::getUrl('view', ['record' => $run]));
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $run->refresh(), 'pageClass' => ViewPayrollRun::class])->assertSee('12,649.47');
        PayItem::query()->where('name', 'Rice allowance')->update(['amount' => 1000]);
        app(PayrollService::class)->recompute($run);
        $line->refresh();
        $this->get(PayItemResource::getUrl())->assertOk()->assertSee('Rice allowance');
        $this->get(RemittanceReports::getUrl())->assertOk()->assertSee('SSS remittance report');
        foreach ([route('payroll-documents.payslip', $line), route('payroll-documents.payslips', $run), route('payroll-documents.register', $run),
            route('payroll-documents.remittance', ['type' => 'tax', 'year' => 2026, 'month' => 12])] as $url) {
            $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->get('/admin')->assertSeeInOrder(['Payroll Runs', 'Pay Items', 'Remittance Reports']);

        $this->actingAs($this->userWithRole('accountant'));
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertActionVisible('post')->assertActionHidden('recompute')
            ->callAction('post')->assertNotified('Payroll posted');
        $this->assertSame('posted', $run->refresh()->status);

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(PayrollRunResource::getUrl())->assertForbidden();
        $this->get(route('payroll-documents.payslip', $line))->assertForbidden();
    }

    public function test_dtr_deductions_can_be_left_out_per_employee_or_per_run(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);

        // Per employee: Ana is set to full basic pay; she is not deducted for being late or the day without pay.
        $this->ana->update(['no_dtr_deductions' => true]);
        $first = $service->generate(2026, 12, 1);
        $ana = $first->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([12500, 0, 13500], [(float) $ana->basic, (float) $ana->absence_deduction, (float) $ana->gross]);
        $this->assertSame([], $ana->details['absences']);
        $this->assertSame('employee', $ana->details['dtr_deductions_waived']);
        $this->assertSame(30, $ana->details['dtr']['late']); // the DTR is still shown
        $register = fn () => Livewire::test(LinesRelationManager::class, ['ownerRecord' => $first->refresh(), 'pageClass' => ViewPayrollRun::class]);
        $register()->assertSee('30 min late, 1 day leave without pay not deducted: DTR deductions are off for this employee (HR &gt; Employees)', false);

        // Back to deducted: the recompute takes it off again.
        $this->ana->update(['no_dtr_deductions' => false]);
        $service->recompute($first);
        $this->assertEquals(1221.27, (float) $first->lines()->where('employee_id', $this->ana->id)->value('absence_deduction'));
        $register()->assertDontSee('not deducted');

        // Per run: turned off on Recompute (and on New payroll), nobody in the cut-off is deducted.
        Livewire::test(ViewPayrollRun::class, ['record' => $first->getRouteKey()])
            ->callAction('recompute', ['dtr_deductions' => false])->assertNotified('Payroll recomputed');
        $first->refresh();
        $this->assertFalse($first->dtr_deductions);
        $ana = $first->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([0, 'run'], [(float) $ana->absence_deduction, $ana->details['dtr_deductions_waived']]);
        $register()->assertSee('30 min late, 1 day leave without pay not deducted: DTR deductions are off for this payroll (Recompute)');
        $this->get(PayrollRunResource::getUrl('view', ['record' => $first]))->assertOk()->assertSee('No DTR deductions in this cut-off.');
        $this->assertTrue(Audit::query()->where('auditable_type', $first->getMorphClass())->where('auditable_id', $first->id)
            ->where('event', 'updated')->get()->contains(fn (Audit $a) => array_key_exists('dtr_deductions', $a->new_values)));

        Livewire::test(ListPayrollRuns::class)->callAction('generate', ['month' => 12, 'year' => 2026, 'cutoff' => 2, 'dtr_deductions' => false]);
        $this->assertFalse(PayrollRun::query()->where(['period_month' => 12, 'cutoff' => 2])->sole()->dtr_deductions);
    }

    public function test_overtime_pay_is_an_option_per_employee_and_per_run(): void
    {
        $this->actingAs($officer = $this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);

        // Approved overtime is entered on Payroll > Overtime; one entry per employee and date.
        $this->get(OvertimeResource::getUrl())->assertOk();
        Livewire::test(ManageOvertimes::class)->callAction('create', ['employee_id' => $this->ana->id, 'work_date' => '2026-12-03', 'hours' => 2, 'reason' => 'Enrollment week'])
            ->assertHasNoActionErrors();
        Livewire::test(ManageOvertimes::class)->callAction('create', ['employee_id' => $this->ana->id, 'work_date' => '2026-12-03', 'hours' => 1, 'reason' => 'Again'])
            ->assertHasActionErrors(['work_date']);
        Overtime::query()->create(['employee_id' => $this->ana->id, 'work_date' => '2026-12-10', 'hours' => 1, 'reason' => 'School program']);
        $this->assertSame($officer->id, Overtime::query()->whereDate('work_date', '2026-12-03')->value('created_by'));

        // The form says whether the chosen employee is paid overtime; when not, it links to their edit page in HR > Employees
        // for those who may change employees (else it says to ask HR).
        $this->assertStringContainsString('Ask HR to turn on Overtime pay (payroll) in HR &gt; Employees &gt; Santos, Ana &gt; Edit',
            (string) OvertimeResource::overtimePayHelp($this->ana->id));
        $this->actingAs(tap($this->userWithRole('payroll_officer'))->assignRole('hr_officer'));
        $help = (string) OvertimeResource::overtimePayHelp($this->ana->id);
        $this->assertStringContainsString('Overtime pay is off for this employee, so this overtime is not paid.', $help);
        $this->assertStringContainsString('href="'.e(EmployeeResource::getUrl('edit', ['record' => $this->ana])).'"', $help);
        $this->assertStringContainsString('href="'.e(EmployeeResource::getUrl('index')).'"', (string) OvertimeResource::overtimePayHelp(null));
        $entry = Overtime::query()->whereDate('work_date', '2026-12-03')->sole();
        Livewire::test(ManageOvertimes::class)->mountAction(TestAction::make('edit')->table($entry))
            ->assertMountedActionModalSee('Turn on overtime pay in HR > Employees');
        $this->ana->update(['overtime_pay' => true]);
        $this->assertStringContainsString('Overtime pay is on for this employee', (string) OvertimeResource::overtimePayHelp($this->ana->id));
        $this->ana->update(['overtime_pay' => false]);

        // Off for the employee (the default): not paid, but noted on the line.
        $first = $service->generate(2026, 12, 1);
        $ana = $first->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals(1000, (float) $ana->earnings);
        $this->assertSame(['hours' => 3, 'rate' => 1.25, 'unpaid' => 'employee'], $ana->details['overtime']);
        $register = fn () => Livewire::test(LinesRelationManager::class, ['ownerRecord' => $first->refresh(), 'pageClass' => ViewPayrollRun::class]);
        $register()->assertSee('3 h overtime not paid: overtime pay is off for this employee (HR &gt; Employees)', false);

        // On for the employee: 3 h x hourly rate (25,000 x 12 / 261 / 8) x 125%, taxable.
        $this->ana->update(['overtime_pay' => true]);
        $service->recompute($first);
        $ana = $first->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([1538.79, 12278.73 + 538.79], [(float) $ana->earnings, (float) $ana->gross]);
        $this->assertEquals(['name' => 'Overtime (3 h x 125%)', 'amount' => 538.79, 'taxable' => true], collect($ana->details['earnings'])->last());
        $this->assertEquals(0, (float) $first->lines()->where('employee_id', $this->ben->id)->value('earnings')); // no overtime entered
        $register()->assertDontSee('overtime not paid');

        // Off for the run (Recompute toggle): nobody is paid overtime in that cut-off.
        Livewire::test(ViewPayrollRun::class, ['record' => $first->getRouteKey()])
            ->callAction('recompute', ['dtr_deductions' => true, 'overtime_pay' => false])->assertNotified('Payroll recomputed');
        $this->assertFalse($first->refresh()->overtime_pay);
        $this->assertSame('run', $first->lines()->where('employee_id', $this->ana->id)->sole()->details['overtime']['unpaid']);
        $register()->assertSee('3 h overtime not paid: overtime pay is off for this payroll (Recompute)');
        $this->get(PayrollRunResource::getUrl('view', ['record' => $first]))->assertSee('No overtime pay in this cut-off.');

        // The rate is in Payroll Setup (General); 150% from January.
        Livewire::test(PayrollSetup::class)->set('data.general.overtime_rate', 150)->set('data.general.effective_from', '2027-01-01')
            ->call('saveKind', 'general')->assertNotified('General rates saved');
        Overtime::query()->create(['employee_id' => $this->ana->id, 'work_date' => '2027-01-05', 'hours' => 2, 'reason' => 'Inventory']);
        $january = app(PayrollService::class)->generate(2027, 1, 1);
        $this->assertSame(1.5, $january->lines()->where('employee_id', $this->ana->id)->sole()->details['overtime']['rate']);

        // Posted: the cut-off's overtime is locked.
        $service->recompute($first, overtimePay: true);
        $service->post($first, $this->userWithRole('accountant'));
        $entry = Overtime::query()->whereDate('work_date', '2026-12-03')->sole();
        $this->assertTrue($entry->locked());
        $this->assertFalse(OvertimeResource::canEdit($entry));
        Livewire::test(ManageOvertimes::class)->callAction('create', ['employee_id' => $this->ben->id, 'work_date' => '2026-12-04', 'hours' => 1, 'reason' => 'Late add'])
            ->assertHasActionErrors(['work_date']);
    }

    public function test_loans_are_deducted_until_paid_and_cut_offs_can_be_skipped_or_paused(): void
    {
        $this->travelTo('2026-12-10');
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);

        // A loan paid in 3 years, every cut-off: 72 deductions, rounded up, so the last is smaller.
        $this->assertSame(347.23, PayItem::installment(25000, 36, 'both'));
        $this->assertSame(694.45, PayItem::installment(25000, 36, 'second'));

        Livewire::test(ManagePayItems::class)->callAction('create', ['employee_id' => $this->ana->id, 'kind' => 'deduction', 'name' => 'Computer loan',
            'loan_amount' => 1100, 'amount' => 400, 'cutoff' => 'both', 'starts_on' => '2026-12-01'])->assertHasNoActionErrors();
        $loan = PayItem::query()->where('name', 'Computer loan')->sole();
        $this->assertTrue($loan->isLoan());
        $loanOf = fn (PayrollRun $run) => collect($run->lines()->where('employee_id', $this->ana->id)->sole()->details['deductions'])
            ->firstWhere('pay_item_id', $loan->id);

        // December 1st cut-off: deducted, 700 left.
        $first = $service->generate(2026, 12, 1);
        $this->assertEquals(['name' => 'Computer loan', 'amount' => 400, 'pay_item_id' => $loan->id, 'balance' => 700], $loanOf($first));
        $service->post($first);
        $this->assertSame(700.0, $loan->balance());

        // Skipped in the December 2nd cut-off; choosing it again deducts it there again.
        $this->assertSame(['2026-12-2', '2027-1-1', '2027-1-2'], array_slice(array_keys($loan->upcomingCutoffs()), 0, 3));
        $second = $service->generate(2026, 12, 2);
        $this->assertNotNull($loanOf($second));
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('skip')->table($loan), ['period' => '2026-12-2', 'reason' => 'Christmas'])
            ->assertNotified('Skipped in December 2026, 2nd cut-off');
        $this->assertNull($loanOf($second));
        $this->assertSame('Christmas', PayItemSkip::query()->sole()->reason);
        $this->assertStringContainsString('(skipped', $loan->upcomingCutoffs()['2026-12-2']);
        $service->toggleSkip($loan, 2026, 12, 2);
        $this->assertNotNull($loanOf($second));
        $service->toggleSkip($loan, 2026, 12, 2);
        $this->assertNull($loanOf($second));
        $this->get(PayItemResource::getUrl())->assertOk()->assertSee('Skipped: December 2026, 2nd cut-off');
        $service->post($second);
        $this->expectValidation(fn () => $service->toggleSkip($loan, 2026, 12, 2), 'already posted');

        // Paused: left out until resumed.
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('pause')->table($loan))->assertNotified('Paused');
        $january = $service->generate(2027, 1, 1);
        $this->assertNull($loanOf($january));
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('pause')->table($loan->refresh()))->assertNotified('Resumed');
        $service->recompute($january);
        $this->assertEquals(400, $loanOf($january)['amount']);
        $service->post($january);

        // The last deduction is the balance, then the loan is paid and no longer deducted.
        $january2 = $service->generate(2027, 1, 2);
        $this->assertEquals([300, 0], [$loanOf($january2)['amount'], $loanOf($january2)['balance']]);
        $service->post($january2);
        $this->assertSame(0.0, $loan->refresh()->balance());
        $this->assertNull($loanOf($service->generate(2027, 2, 1)));
        $this->get(PayItemResource::getUrl())->assertOk()->assertSee('Paid');
        $this->assertTrue(Audit::query()->where('auditable_type', (new PayItemSkip)->getMorphClass())->exists());
    }

    public function test_consultants_are_paid_in_their_own_payroll_without_contributions(): void
    {
        $this->travelTo('2026-12-20');
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        $carlo = $this->hire(['last_name' => 'Cruz', 'first_name' => 'Carlo', 'date_hired' => '2026-01-05'],
            ['employment_status' => EmploymentStatus::Consultant, 'rate' => 30000, 'starts_on' => '2026-01-05']);
        $carlo->update(['sss_no' => '34-7654321-0', 'peraa_no' => 'P-1']);
        app(AttendanceService::class)->record($carlo, '2026-12-01', '09:30', '12:00'); // late and undertime: not deducted
        $loan = PayItem::query()->create(['employee_id' => $carlo->id, 'kind' => 'deduction', 'name' => 'Salary loan', 'loan_amount' => 6000, 'amount' => 1000, 'cutoff' => 'both']);

        // The employees' payroll leaves consultants out; the consultant payroll pays only them.
        $employees = $service->generate(2026, 12, 2);
        $this->assertFalse($employees->lines()->where('employee_id', $carlo->id)->exists());
        $this->assertTrue($employees->lines()->where('employee_id', $this->ana->id)->exists());
        $first = $service->generate(2026, 12, 1, payees: 'consultants');
        $second = $service->generate(2026, 12, 2, payees: 'consultants');
        $this->assertSame(['December 2026, 2nd cut-off (Dec 16-31), consultants', [$carlo->id]], [$second->label, $second->lines()->pluck('employee_id')->all()]);
        $this->expectValidation(fn () => $service->generate(2026, 12, 2, payees: 'consultants'), 'already a consultant payroll for that cut-off');

        // Half the monthly salary, no DTR deductions, no SSS / PhilHealth / Pag-IBIG / PERAA even on the 2nd cut-off;
        // tax from the table on 15,000: (15,000 - 10,417) x 15% = 687.45; the loan is deducted.
        foreach ([$first, $second] as $run) {
            $line = $run->lines()->sole();
            $this->assertEquals([15000, 0, 15000, 0, 0, 0, 0, 0, 0, 0, 687.45, 1000, 13312.55],
                [$line->basic, $line->absence_deduction, $line->gross, $line->sss_ee, $line->sss_er, $line->philhealth_ee, $line->philhealth_er,
                    $line->pagibig_ee, $line->peraa_ee, $line->peraa_er, $line->withholding_tax, $line->other_deductions, $line->net]);
            $this->assertSame('consultant', $line->details['dtr_deductions_waived']);
        }

        // Skipping the loan's cut-off recomputes the consultant payroll, not the employees'.
        $service->toggleSkip($loan, 2026, 12, 2, 'Holiday');
        $this->assertEquals(0, (float) $second->lines()->sole()->other_deductions);
        $this->assertSame($second->id, PayrollRun::regularFor($carlo, 2026, 12, 2)->id);
        $this->assertSame($employees->id, PayrollRun::regularFor($this->ana, 2026, 12, 2)->id);

        // Posted to Professional Fees.
        $service->post($first, $accountant = $this->userWithRole('accountant'));
        $entry = JournalEntry::query()->with('lines')->where('source_type', 'payroll_run')->where('source_id', $first->id)->sole();
        $this->assertEquals(15000, (float) $entry->lines->firstWhere('chart_account_id', ChartAccount::query()->where('system_key', 'consultant_fees_expense')->value('id'))->debit);

        // 13th month pay, 2nd half: December's two consultant cut-offs (30,000) and June to November projected (180,000)
        // = 210,000 / 12 = 17,500; no exemption, a flat 10% tax = 1,750.
        $thirteenth = $service->generateThirteenthMonth(2026, 2);
        $carlo13 = $thirteenth->lines()->where('employee_id', $carlo->id)->sole();
        $this->assertEquals([17500, 0, 17500, 1750, 15750], [$carlo13->basic, $carlo13->details['thirteenth_month']['exempt'], $carlo13->details['taxable'], $carlo13->withholding_tax, $carlo13->net]);
        $this->assertSame([210000.0, 30000.0, true], [(float) $carlo13->details['thirteenth_month']['basic_earned'], (float) $carlo13->details['thirteenth_month']['from_payroll'], $carlo13->details['thirteenth_month']['consultant']]);
        Livewire::test(ThirteenthMonthReport::class)->assertSee(['Cruz, Carlo', '17,500.00']);

        $this->get(PayrollRunResource::getUrl('view', ['record' => $second]))->assertOk()->assertSee('Consultants: salary without DTR deductions');
        Livewire::test(ListPayrollRuns::class)->callAction('consultant_payroll', ['month' => 1, 'year' => 2027, 'cutoff' => 1, 'overtime_pay' => true])
            ->assertNotified('Consultant payroll computed');
        $this->assertSame('consultants', PayrollRun::query()->where(['period_year' => 2027, 'period_month' => 1])->sole()->payees);
    }

    public function test_loans_are_refused_when_net_pay_would_fall_under_the_cap(): void
    {
        $this->travelTo('2026-12-20');
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        $service->generate(2026, 12, 1);
        $service->generate(2026, 12, 2);

        // December net 12,149.47 + 10,923.80 plus the SSS loan deduction 500 = 23,573.27 before Pay Items; less the SSS
        // loan (500 a month) and the new loan, it must stay at least 30% of 25,000 = 7,500.
        $this->assertEquals(['salary' => 25000, 'floor' => 7500, 'net_before_items' => 23573.27, 'deductions' => 16500, 'net_after' => 7073.27,
            'basis' => 'payroll of December 2026'], app(LoanCapService::class)->compute($this->ana, 16000));
        $loan = ['employee_id' => $this->ana->id, 'kind' => 'deduction', 'name' => 'Salary loan', 'loan_amount' => 50000, 'cutoff' => 'both', 'starts_on' => '2027-01-01'];
        $refused = Livewire::test(ManagePayItems::class)->callAction('create', [...$loan, 'amount' => 8000])->assertHasActionErrors(['amount']);
        $this->assertStringContainsString('net pay after this loan would be ₱7,073.27 a month, under the ₱7,500.00 minimum (30% of the ₱25,000.00 monthly salary). Lower the amount per cut-off to ₱7,786.63 or less',
            $refused->errors()->first('mountedActions.0.data.amount'));
        Livewire::test(ManagePayItems::class)->callAction('create', [...$loan, 'amount' => 7000])->assertHasNoActionErrors();
        $item = PayItem::query()->where('name', 'Salary loan')->sole();

        // Raising it is checked again (without counting the loan twice); lowering it is not.
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('edit')->table($item), ['amount' => 7900])->assertHasActionErrors(['amount']);
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('edit')->table($item), ['amount' => 7500])->assertHasNoActionErrors();
        $this->assertSame('7500.00', $item->refresh()->amount);

        // Payroll Setup > Loan cap: turned off, any loan is allowed.
        $this->get(PayrollSetup::getUrl(['tab' => 'loan-cap::data::tab']))->assertOk()->assertSee('Check loans against the cap');
        Livewire::test(PayrollSetup::class)->set('data.loans.enabled', false)->set('data.loans.min_net_rate', 40)
            ->call('saveKind', 'loans')->assertNotified('Loan cap rates saved');
        $this->assertEquals(['enabled' => false, 'min_net_rate' => 0.4], app(PayrollRateService::class)->get('loans'));
        Livewire::test(ManagePayItems::class)->callAction('create', [...$loan, 'name' => 'Emergency loan', 'amount' => 9000])->assertHasNoActionErrors();
    }

    public function test_loan_balances_report_shows_each_loan_with_its_history(): void
    {
        $this->travelTo('2026-12-10');
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        $computer = PayItem::query()->create(['employee_id' => $this->ana->id, 'kind' => 'deduction', 'name' => 'Computer loan', 'loan_amount' => 1000, 'amount' => 400, 'cutoff' => 'both']);
        $salary = PayItem::query()->create(['employee_id' => $this->ana->id, 'kind' => 'deduction', 'name' => 'Salary loan', 'loan_amount' => 300, 'amount' => 300, 'cutoff' => 'first']);
        $service->post($service->generate(2026, 12, 1));
        $service->toggleSkip($computer, 2026, 12, 2, 'Christmas');
        $service->post($service->generate(2026, 12, 2));

        $report = app(LoanReportService::class)->report();
        $this->assertSame(['Computer loan', 'Salary loan'], $report['rows']->pluck('loan_name')->all());
        $row = $report['rows']->firstWhere('id', $computer->id);
        $this->assertEquals([1000, 400, 600, 2, 'active'], [$row['loan'], $row['deducted'], $row['balance'], $row['remaining'], $row['status']]);
        $this->assertSame([['December 2026, 1st cut-off', 400.0, 600.0, null], ['December 2026, 2nd cut-off', null, null, 'Skipped: Christmas']],
            array_map(fn (array $e) => [$e['cutoff'], $e['amount'], $e['balance'], $e['note']], $row['history']));
        $this->assertSame('paid', $report['rows']->firstWhere('id', $salary->id)['status']);
        $this->assertEquals(['loan' => 1300, 'deducted' => 700, 'balance' => 600], $report['totals']);
        $this->assertSame(['Salary loan'], app(LoanReportService::class)->report(null, 'paid')['rows']->pluck('loan_name')->all());

        $salary->delete();
        $this->assertSame('removed', app(LoanReportService::class)->report($this->ana->id)['rows']->firstWhere('id', $salary->id)['status']);
        $computer->update(['paused' => true]);
        $this->assertSame(['Computer loan'], app(LoanReportService::class)->report(null, 'paused')['rows']->pluck('loan_name')->all());

        $this->get(LoanBalances::getUrl())->assertOk()->assertSee('Computer loan')->assertSee('Skipped: Christmas')->assertSee('600.00');
        Livewire::test(LoanBalances::class)->set('data.status', 'removed')->assertSee('Salary loan')->assertDontSee('Skipped: Christmas');
        $pdf = $this->get(route('payroll-documents.loans', ['employee_id' => $this->ana->id, 'history' => 0]));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(LoanBalances::getUrl())->assertForbidden();
        $this->get(route('payroll-documents.loans'))->assertForbidden();
    }

    public function test_loans_can_be_paid_in_advance_or_in_full_outside_or_through_payroll(): void
    {
        $this->travelTo('2026-12-10');
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        $loan = PayItem::query()->create(['employee_id' => $this->ana->id, 'kind' => 'deduction', 'name' => 'Computer loan', 'loan_amount' => 2500, 'amount' => 400, 'cutoff' => 'both']);
        $loanOf = fn (PayrollRun $run) => collect($run->lines()->where('employee_id', $this->ana->id)->sole()->details['deductions'])->firstWhere('pay_item_id', $loan->id);
        $first = $service->generate(2026, 12, 1);
        $service->post($first);

        // Outside payroll: cash with an OR no.; the balance goes down, and the same amount per cut-off goes on.
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('payLoan')->table($loan),
            ['method' => 'cash', 'full_balance' => false, 'amount' => 500, 'paid_on' => '2026-12-10', 'reference' => 'OR-1001'])
            ->assertNotified('Payment recorded');
        $this->assertSame(1600.0, $loan->balance());
        $this->expectValidation(fn () => $service->payLoan($loan, ['method' => 'cash', 'amount' => 1600.01, 'paid_on' => '2026-12-10']), 'not over the balance');

        // Through payroll: 700 in the December 2nd cut-off instead of 400 (a draft there is computed again).
        $second = $service->generate(2026, 12, 2);
        $this->assertEquals(400, $loanOf($second)['amount']);
        $service->payLoan($loan, ['method' => 'payroll', 'amount' => 700, 'period' => '2026-12-2']);
        $this->assertEquals(['Computer loan (advance payment)', 700, 900, 'advance'], array_values(array_intersect_key($loanOf($second), array_flip(['name', 'amount', 'balance', 'payment']))));
        $this->expectValidation(fn () => $service->payLoan($loan, ['method' => 'payroll', 'amount' => 100, 'period' => '2026-12-2']), 'already set for that cut-off');
        $service->post($second);
        $this->expectValidation(fn () => $service->cancelLoanPayment($loan->payments()->where('method', 'payroll')->sole()), 'already posted');
        $this->assertSame(900.0, $loan->refresh()->balance());

        // The full balance through payroll in January, even with the loan paused; then it is paid.
        $loan->update(['paused' => true]);
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('payLoan')->table($loan),
            ['method' => 'payroll', 'full_balance' => true, 'period' => '2027-1-1'])->assertNotified('Payment recorded');
        $january = $service->generate(2027, 1, 1);
        $this->assertEquals(['Computer loan (full payment)', 900, 0], [$loanOf($january)['name'], $loanOf($january)['amount'], $loanOf($january)['balance']]);
        $this->assertDatabaseHas('payroll_lines', ['payroll_run_id' => $january->id, 'employee_id' => $this->ana->id]);
        $service->post($january);
        $this->assertSame(0.0, $loan->refresh()->balance());
        $this->expectValidation(fn () => $service->payLoan($loan, ['method' => 'cash', 'full_balance' => true, 'paid_on' => '2027-01-10']), 'already paid');
        Livewire::test(ManagePayItems::class)->assertTableActionHidden('payLoan', $loan);

        // History: each payment and deduction by date (the cash on Dec 10 before the Dec 15 payday).
        $row = app(LoanReportService::class)->report($this->ana->id)['rows']->firstWhere('id', $loan->id);
        $this->assertEquals([2500, 0, 'paid'], [$row['deducted'], $row['balance'], $row['status']]);
        $this->assertSame([[500.0, 'Advance payment outside payroll, Dec 10, 2026 (ref. OR-1001)'], [400.0, null], [700.0, 'Advance payment through payroll'], [900.0, 'Full payment through payroll']],
            array_map(fn (array $e) => [$e['amount'], $e['note']], $row['history']));

        // A cash payment can be cancelled: the balance is back.
        $cash = $loan->payments()->where('method', 'cash')->sole();
        Livewire::test(ManagePayItems::class)->callAction(TestAction::make('cancelPayment')->table($loan), ['payment_id' => $cash->id])->assertNotified('Payment cancelled');
        $this->assertSame(500.0, $loan->refresh()->balance());
        $this->assertSoftDeleted($cash);
        $this->assertTrue(Audit::query()->where('auditable_type', (new LoanPayment)->getMorphClass())->where('event', 'created')->exists());
    }

    public function test_pay_history_breaks_down_earnings_and_deductions_by_employee_or_by_item(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        // Ben's computer loan: 400 a cut-off, 1,000 paid in cash on Dec 5, and a 700 advance through the 2nd cut-off.
        $loan = PayItem::query()->create(['employee_id' => $this->ben->id, 'kind' => 'deduction', 'name' => 'Computer loan', 'loan_amount' => 5000, 'amount' => 400, 'cutoff' => 'both']);
        $service->payLoan($loan, ['method' => 'cash', 'amount' => 1000, 'paid_on' => '2026-12-05', 'reference' => 'OR-9']);
        $service->payLoan($loan, ['method' => 'payroll', 'amount' => 700, 'period' => '2026-12-2']);
        $first = $service->generate(2026, 12, 1);
        $service->post($first);
        $second = $service->generate(2026, 12, 2); // a draft
        $history = app(PayHistoryService::class);
        $this->assertSame('Computer loan (advance payment)', PayHistoryService::itemName('Computer loan (advance payment)'));

        $this->assertSame(['Holiday pay', 'Overtime', 'Late'], array_map(PayHistoryService::itemName(...), ['Holiday pay (2 days)', 'Overtime (3 h x 125%)', 'Late']));

        // By employee: each payroll a row, each earning and deduction a column; the draft is marked.
        $report = $history->byEmployee(null, '2026-12', '2026-12');
        $this->assertSame(['Reyes, Ben', 'Santos, Ana'], array_column($report['employees'], 'name'));
        $this->assertSame(['Basic Pay', 'Tardiness', 'Leave Without Pay', 'Rice allowance'], array_values(array_intersect(['Basic Pay', 'Tardiness', 'Leave Without Pay', 'Rice allowance'], $report['earnings'])));
        $this->assertContains('SSS loan', $report['deductions']);
        $this->assertSame(['SSS/EC Premiums', 'PhilHealth Premiums', 'HDMF Premiums'], array_slice($report['deductions'], 0, 3)); // payslip order
        $ana = $report['employees'][1];
        $this->assertSame([false, true], array_column($ana['rows'], 'draft'));
        $this->assertEquals([-71.84, -1149.43, 1000, 12278.73, 129.26, 12149.47], [$ana['rows'][0]['earnings']['Tardiness'], $ana['rows'][0]['earnings']['Leave Without Pay'],
            $ana['rows'][0]['earnings']['Rice allowance'], $ana['rows'][0]['gross'], $ana['rows'][0]['total_deductions'], $ana['rows'][0]['net']]);
        $this->assertEquals(2000, $ana['totals']['earnings']['Rice allowance']);
        $this->assertEquals(round($ana['rows'][0]['net'] + $ana['rows'][1]['net'], 2), $ana['totals']['net']);
        $this->assertSame([], $history->byEmployee(null, '2026-11', '2026-11')['employees']);

        // Loan advances: the payment outside payroll is a row of its own (not in gross or net); the advance through
        // payroll is its own column.
        $ben = $history->byEmployee($this->ben->id, '2026-12', '2026-12')['employees'][0];
        $this->assertSame(['Paid outside payroll, Dec 5, 2026 (ref. OR-9)', 'December 2026 1st', 'December 2026 2nd'], array_column($ben['rows'], 'payroll'));
        $this->assertEquals([['Computer loan (advance payment)' => 1000], null, null], [$ben['rows'][0]['deductions'], $ben['rows'][0]['gross'], $ben['rows'][0]['net']]);
        $this->assertEquals(400, $ben['rows'][1]['deductions']['Computer loan']);
        $this->assertEquals(700, $ben['rows'][2]['deductions']['Computer loan (advance payment)']);
        $this->assertEquals([400, 1700], [$ben['totals']['deductions']['Computer loan'], $ben['totals']['deductions']['Computer loan (advance payment)']]);
        $this->assertEquals(round($ben['rows'][1]['net'] + $ben['rows'][2]['net'], 2), $ben['totals']['net']);
        $advance = $history->byItem('Computer loan (advance payment)', '2026-12', '2026-12');
        $this->assertSame([$second->id => 'Dec 2026 2nd (draft)', 'outside' => 'Outside payroll'], $advance['columns']);
        $this->assertEquals([$second->id => 700, 'outside' => 1000], $advance['rows'][0]['amounts']);
        $this->assertEquals(1700, $advance['totals']['total']);
        $this->assertArrayHasKey('Computer loan (advance payment)', $history->itemOptions('2026-12', '2026-12'));
        $this->assertSame([], $history->byEmployee($this->ben->id, '2026-11', '2026-11')['employees']);

        // By item: one earning or deduction, each employee a row and each payroll a column.
        $this->assertSame('Deduction: SSS loan', $history->itemOptions('2026-12', '2026-12')['SSS loan']);
        $this->assertSame('Earning: Rice allowance', $history->itemOptions('2026-12', '2026-12')['Rice allowance']);
        $loan = $history->byItem('SSS loan', '2026-12', '2026-12');
        $this->assertSame([$second->id => 'Dec 2026 2nd (draft)'], $loan['columns']);
        $this->assertEquals(['Santos, Ana', [$second->id => 500.0], 500.0], [$loan['rows'][0]['name'], $loan['rows'][0]['amounts'], $loan['totals']['total']]);
        $this->assertSame('deductions', $loan['kind']);

        $this->get(PayHistory::getUrl())->assertOk()->assertSee('Rice allowance')->assertSee('(draft)')->assertSee('Paid outside payroll, Dec 5, 2026 (ref. OR-9)');
        $this->travelTo('2027-01-20');
        Livewire::test(PayHistory::class)->assertSet('data.from', '2026-12')->assertSet('data.to', '2027-01'); // last month to this month
        $this->assertArrayHasKey('2026-12', PayHistory::monthOptions());
        $this->travelBack();
        Livewire::test(PayHistory::class)->set('data.from', '2026-12')->set('data.to', '2026-12')->assertSee('12,149.47')
            ->set('data.view', 'item')->assertSee('Choose an earning or deduction.')
            ->set('data.item', 'Rice allowance')->assertSee('Earning: Rice allowance')->assertSee('2,000.00');
        foreach ([['view' => 'employee', 'from' => '2026-12', 'to' => '2026-12'], ['view' => 'item', 'item' => 'SSS loan', 'from' => '2026-12', 'to' => '2026-12']] as $query) {
            $this->get(route('payroll-documents.pay-history', $query))->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        // Excel: by employee, a row per employee and payroll, amounts as numbers, a TOTAL row.
        $xlsx = $this->get(route('payroll-documents.pay-history-excel', ['view' => 'employee', 'from' => '2026-12', 'to' => '2026-12']))->assertOk();
        $this->assertStringContainsString('pay-history-2026-12-to-2026-12.xlsx', $xlsx->headers->get('content-disposition'));
        $sheet = IOFactory::load($xlsx->baseResponse->getFile()->getPathname())->getActiveSheet();
        $rows = $sheet->toArray(null, false, false);
        $header = $rows[2];
        $this->assertSame(['Employee no.', 'Employee', 'Payroll', 'Status', 'Basic Pay'], array_slice($header, 0, 5));
        $ana = collect($rows)->first(fn (array $r) => $r[1] === 'Santos, Ana' && $r[3] === 'Posted');
        $this->assertEquals([12278.73, 12149.47, 1000], [$ana[array_search('Gross', $header)], $ana[array_search('Net pay', $header)], $ana[array_search('Rice allowance', $header)]]);
        $anaTotal = collect($rows)->keys()->first(fn (int $i) => $rows[$i][1] === 'Santos, Ana' && $rows[$i][2] === 'Total'); // after her payrolls
        $this->assertSame([3, 'Total', null], [collect($rows)->keys()->filter(fn (int $i) => $rows[$i][1] === 'Santos, Ana')->count(), $rows[$anaTotal][2], $rows[$anaTotal][3]]);
        $this->assertEquals([2000, 25778.73], [$rows[$anaTotal][array_search('Rice allowance', $header)], $rows[$anaTotal][array_search('Gross', $header)]]);
        $this->assertTrue($sheet->getStyle('A'.($anaTotal + 1))->getFont()->getBold());
        $this->assertSame('TOTAL', end($rows)[0]);
        $this->assertSame('#,##0.00', $sheet->getStyle('E4')->getNumberFormat()->getFormatCode());
        // By item.
        $xlsx = $this->get(route('payroll-documents.pay-history-excel', ['view' => 'item', 'item' => 'SSS loan', 'from' => '2026-12', 'to' => '2026-12']))->assertOk();
        $rows = IOFactory::load($xlsx->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
        $this->assertSame(['Employee no.', 'Employee', 'Dec 2026 2nd (draft)', 'Total'], $rows[2]);
        $this->assertEquals(['Santos, Ana', 500, 500], array_slice($rows[3], 1, 3));
        Livewire::test(PayHistory::class)->assertSee('Export to Excel');

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(PayHistory::getUrl())->assertForbidden();
        $this->get(route('payroll-documents.pay-history'))->assertForbidden();
        $this->get(route('payroll-documents.pay-history-excel'))->assertForbidden();
    }

    public function test_daily_paid_employees_get_holiday_pay(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $carla = $this->hire(['last_name' => 'Cruz', 'first_name' => 'Carla'], ['pay_basis' => PayBasis::Daily, 'rate' => 600]);
        foreach (['2026-12-08' => 'Feast of the Immaculate Conception', '2026-12-09' => 'Holiday on leave', '2026-12-10' => 'Worked holiday', '2026-12-12' => 'Saturday holiday'] as $date => $name) {
            EdtrHoliday::query()->create(['holiday_date' => $date, 'name' => $name]);
        }
        EdtrSetting::query()->create(['section' => 'rest-days', 'values' => ['days' => [6, 7]]]);
        app(AttendanceService::class)->record($carla, '2026-12-10', '08:00', '18:00');
        LeaveRequest::query()->create(['employee_id' => $carla->id, 'leave_type_id' => $this->leaveType('VL')->id, 'starts_on' => '2026-12-09',
            'ends_on' => '2026-12-09', 'half_day' => false, 'days' => 1, 'reason' => 'Errand', 'status' => LeaveStatus::Approved]);

        // Paid: Dec 8 (not worked). Not again: Dec 9 (paid leave), Dec 10 (worked, in days worked), Dec 12 (Saturday, rest day).
        $first = app(PayrollService::class)->generate(2026, 12, 1);
        $line = $first->lines()->where('employee_id', $carla->id)->sole();
        $this->assertEquals([1200, 600, 1800], [(float) $line->basic, (float) $line->earnings, (float) $line->gross]);
        $this->assertSame(1, $line->details['holiday_days']);
        $this->assertEquals(['name' => 'Holiday pay (1 day)', 'amount' => 600, 'taxable' => true], collect($line->details['earnings'])->sole());

        // Monthly-paid already have holidays in their rate; hourly-paid are paid by hours worked.
        $this->assertSame(0, $first->lines()->where('employee_id', $this->ana->id)->sole()->details['holiday_days']);
        $this->assertSame(0, $first->lines()->where('employee_id', $this->ben->id)->sole()->details['holiday_days']);
    }

    public function test_payslip_lists_only_the_items_with_an_amount(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        $first = $service->generate(2026, 12, 1);
        $second = $service->generate(2026, 12, 2);
        $slip = fn (PayrollRun $run) => view('payroll::pdf.payslips', ['run' => $run, 'school' => ['name' => 'PWC Davao'],
            'lines' => $run->lines()->with('employee')->where('employee_id', $this->ana->id)->get()])->render();

        // 1st cut-off: late and the day without pay are negative earnings; no SSS, PhilHealth or HDMF yet.
        $html = $slip($first);
        $this->assertStringContainsString('Payroll Period: 12/01/2026 - 12/15/2026', $html);
        $this->assertStringContainsString('Santos, Ana', $html);
        foreach (['Basic Pay', 'Tardiness', '-71.84', 'Leave Without Pay (1 day)', '-1,149.43', 'Rice allowance', 'W/ Tax', 'GROSS PAY:', 'TOTAL DEDUCTIONS:', 'NET PAY:', 'Signature over printed name'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['SSS/EC Premiums', 'PhilHealth Premiums', 'HDMF Premiums', 'PERAA', 'Undertime', 'SSS loan'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }

        // 2nd cut-off: the premiums and the SSS loan; no tardiness.
        $html = $slip($second);
        foreach (['SSS/EC Premiums', 'PhilHealth Premiums', 'HDMF Premiums', 'SSS loan'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Tardiness', $html);

        // On paper: two side by side, 4 a page while each payslip fits half a page, else 2 a page.
        $layout = app(PayslipLayout::class);
        $line = $first->lines()->with('employee')->where('employee_id', $this->ana->id)->sole();
        $short = collect(array_fill(0, 6, $line));
        $this->assertSame([2, 1], array_map('count', $layout->pages($short, $first)));
        $long = (clone $line)->forceFill(['details' => [...$line->details,
            'earnings' => array_fill(0, PayslipLayout::HALF_PAGE_ITEMS, ['name' => 'Allowance', 'amount' => 100, 'taxable' => true])]]);
        $pages = $layout->pages(collect([$line, $line, $long, $line, $line, $line]), $first);
        $this->assertSame([[true], [false], [true]], array_map(fn (array $page) => array_column($page, 'short'), $pages));
        $this->assertSame([1, 1, 1], array_map('count', $pages)); // the long payslip's row takes its own page
    }

    public function test_payroll_setup_rates_are_effective_dated(): void
    {
        $this->actingAs($officer = $this->userWithRole('payroll_officer'));
        $rates = app(PayrollRateService::class);
        $this->assertSame(0.05, (float) $rates->get('sss', '2026-12-31')['ee_rate']);
        $this->assertCount(6, $rates->get('tax', '2026-12-31')['brackets']);

        // New SSS rates from January 2027, entered as percents on the page.
        $this->get(PayrollSetup::getUrl())->assertOk()->assertSee('SSS contribution table in effect today')->assertSee('Starting rates');
        Livewire::test(PayrollSetup::class)
            ->set('data.sss.ee_rate', 6)->set('data.sss.effective_from', '2027-01-01')->set('data.sss.remarks', 'New SSS table')
            ->call('saveKind', 'sss')->assertNotified('SSS rates saved');
        $this->assertSame([0.05, 0.06], [(float) app(PayrollRateService::class)->get('sss', '2026-12-31')['ee_rate'], (float) app(PayrollRateService::class)->get('sss', '2027-01-15')['ee_rate']]);

        // A new tax table, and a bad one is refused.
        Livewire::test(PayrollSetup::class)
            ->set('data.tax.brackets', [['over' => 0, 'base' => 0, 'rate' => 0], ['over' => 20000, 'base' => 0, 'rate' => 10]])
            ->set('data.tax.effective_from', '2027-01-01')->call('saveKind', 'tax')->assertNotified('Withholding tax rates saved');
        Livewire::test(PayrollSetup::class)
            ->set('data.tax.brackets', [['over' => 5000, 'base' => 0, 'rate' => 10]])
            ->set('data.tax.effective_from', '2027-02-01')->call('saveKind', 'tax')->assertNotified('Not saved');
        $this->assertSame(2, PayrollRate::query()->where('kind', 'tax')->count());

        // December keeps the old rates; January uses the new ones.
        $service = app(PayrollService::class);
        $december = $service->generate(2026, 12, 2);
        $january = $service->generate(2027, 1, 2);
        $this->assertEquals([1250, 1.2], [(float) $december->lines()->where('employee_id', $this->ana->id)->value('sss_ee'), (float) $december->lines()->where('employee_id', $this->ana->id)->value('withholding_tax')]);
        $janAna = $january->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([1500, 0], [(float) $janAna->sss_ee, (float) $janAna->withholding_tax]);

        // Rates covered by posted payroll can't change or be removed.
        $service->post($december, $this->userWithRole('accountant'));
        Livewire::test(PayrollSetup::class)->set('data.philhealth.effective_from', '2026-12-01')->call('saveKind', 'philhealth')->assertNotified('Not saved');
        $this->expectValidation(fn () => $rates->delete(PayrollRate::query()->where('kind', 'tax')->oldest('effective_from')->first()), "can't be removed");
        Livewire::test(PayrollSetup::class)->call('removeVersion', PayrollRate::query()->where('kind', 'tax')->latest('effective_from')->value('id'))->assertNotified('Rates removed');

        // The school head sees the tables but can't change them; others can't open the page.
        $this->actingAs($this->userWithRole('school_head'));
        $this->get(PayrollSetup::getUrl())->assertOk();
        Livewire::test(PayrollSetup::class)->call('saveKind', 'sss')->assertForbidden();
        $this->actingAs($this->userWithRole('cashier'));
        $this->get(PayrollSetup::getUrl())->assertForbidden();
        $this->actingAs($officer);
        $this->get('/admin')->assertSee('Payroll Setup');
    }

    public function test_peraa_premiums_for_members(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $this->ana->update(['peraa_no' => 'PERAA-0001']);
        $this->get(PayrollSetup::getUrl().'?tab=tables-peraa-tab')->assertOk()->assertSee('1 member')->assertSee('PERAA-0001');

        // The school's share must be at least 4%; an optional employee share of 2% from January.
        Livewire::test(PayrollSetup::class)->set('data.peraa.er_rate', 3)->set('data.peraa.effective_from', '2027-01-01')
            ->call('saveKind', 'peraa')->assertNotified('Not saved');
        Livewire::test(PayrollSetup::class)->set('data.peraa.ee_rate', 2)->set('data.peraa.effective_from', '2027-01-01')
            ->call('saveKind', 'peraa')->assertNotified('PERAA rates saved');

        // The whole month's PERAA premium is on the 1st cut-off; SSS, PhilHealth and Pag-IBIG stay on the 2nd.
        $service = app(PayrollService::class);
        $first = $service->generate(2026, 12, 1);
        $firstAna = $first->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([1000, 0, 0, 0], [(float) $firstAna->peraa_er, (float) $firstAna->peraa_ee, (float) $firstAna->sss_ee, (float) $firstAna->pagibig_ee]);
        $december = $service->generate(2026, 12, 2);
        $ana = $december->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([0, 0, 10923.8], [(float) $ana->peraa_er, (float) $ana->peraa_ee, (float) $ana->net]);
        $this->assertGreaterThan(0, (float) $ana->sss_ee);
        $this->assertEquals(0, (float) $first->lines()->where('employee_id', $this->ben->id)->value('peraa_er')); // no PERAA no.

        $january = $service->generate(2027, 1, 1);
        $janAna = $january->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([1000, 500], [(float) $janAna->peraa_er, (float) $janAna->peraa_ee]);
        $this->assertEquals(round((float) $janAna->gross - $janAna->employeeContributions() - (float) $janAna->withholding_tax - (float) $janAna->other_deductions, 2), (float) $janAna->net);
        $this->assertEquals(312.45, (float) $janAna->withholding_tax); // the employee share is taxable unless the plan qualifies

        // Posted: PERAA Premiums Payable gets both shares; the remittance list shows them.
        $service->post($first, $accountant = $this->userWithRole('accountant'));
        $service->post($december, $accountant);
        $entry = JournalEntry::query()->with('lines')->where('source_type', 'payroll_run')->where('source_id', $first->id)->sole();
        $peraaPayable = ChartAccount::query()->where('system_key', 'peraa_payable')->sole();
        $this->assertSame('2120', $peraaPayable->code);
        $this->assertEquals(1000, (float) $entry->lines->firstWhere('chart_account_id', $peraaPayable->id)->credit);
        $this->assertEquals(round($entry->lines->sum('debit'), 2), round($entry->lines->sum('credit'), 2));
        $report = app(RemittanceService::class)->report('peraa', 2026, 12);
        $this->assertSame('PERAA premium remittance list', $report['title']);
        $this->assertSame([['PERAA-0001', 0.0, 1000.0, 1000.0]], $report['rows']->map(fn ($r) => [$r['id_no'], $r['ee'], $r['er'], $r['total']])->all());
        $this->get(route('payroll-documents.remittance', ['type' => 'peraa', 'year' => 2026, 'month' => 12]))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_thirteenth_month_pay_report(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        $service->generate(2026, 12, 1);
        $service->generate(2026, 12, 2);
        $reports = app(ThirteenthMonthReportService::class);

        // Before the 13th month payroll: basic earned by month from regular payroll (December: 25,000 less 1,221.27
        // late and leave without pay) and 1/12 of it accrued.
        $report = $reports->report(2026);
        $ana = $report['rows']->firstWhere('name', 'Santos, Ana');
        $this->assertEquals([0.0, 23778.73, 23778.73, [1 => 0.0, 2 => 1981.56], [1 => null, 2 => null]], [$ana['months'][11], $ana['months'][12], $ana['earned'], $ana['accrued'], $ana['paid']]);
        $this->assertSame('From 2 cut-offs of regular payroll (2 draft) · 1st half (Jan-May): not yet generated · 2nd half (Jun-Dec): not yet generated',
            ThirteenthMonthReportService::basis($report));
        $this->get(ThirteenthMonthReport::getUrl())->assertOk()->assertSee('23,778.73')->assertSee('1,981.56')->assertDontSee('Net</th>', false);

        // Once a half is generated: its 13th month pay (with the projected part), tax and net; the other half shows "-".
        $run = $service->generateThirteenthMonth(2026, 2, '2026-12-18');
        $report = $reports->report(2026);
        $ana = $report['rows']->firstWhere('name', 'Santos, Ana');
        $this->assertEquals([[1 => null, 2 => 14481.56], 12500.0, 0.0, 14481.56], [$ana['paid'], $ana['projected'][2], $ana['tax'], $ana['net']]);
        $this->assertEquals(round((float) $run->lines()->sum('net'), 2), $report['totals']['net']);
        Livewire::test(ThirteenthMonthReport::class)->assertSee(['14,481.56', 'incl. 12,500.00 proj.', '2nd half (Jun-Dec): draft, pay date Dec 18, 2026'])
            ->assertSee(route('payroll-documents.thirteenth-month', ['year' => 2026]))
            ->set('data.year', 2025)->assertSee('No payroll in 2025.');

        $this->get(route('payroll-documents.thirteenth-month', ['year' => 2026]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('payroll-documents.thirteenth-month-excel', ['year' => 2026]))->assertOk()->assertDownload('thirteenth-month-2026.xlsx');
        $sheet = (new ThirteenthMonthExport($report))->array();
        $this->assertSame(['Employee no.', 'Employee', 'Jan'], array_slice($sheet[2], 0, 3));
        $this->assertSame(['Basic earned', 'Accrued 1st half (Jan-May)', 'Accrued 2nd half (Jun-Dec)', '13th month pay 1st half (Jan-May)',
            '13th month pay 2nd half (Jun-Dec)', 'Tax', 'Net'], array_slice($sheet[2], 14));
        $this->assertSame('TOTAL', end($sheet)[0]);

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(ThirteenthMonthReport::getUrl())->assertForbidden();
        $this->get(route('payroll-documents.thirteenth-month', ['year' => 2026]))->assertForbidden();
    }

    public function test_thirteenth_month_pay(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $carla = $this->hire(['last_name' => 'Cruz', 'first_name' => 'Carla', 'date_hired' => '2026-10-01'], ['rate' => 24000]);
        $service = app(PayrollService::class);
        $service->generate(2026, 12, 1);
        $service->generate(2026, 12, 2);

        // Paid in two halves; the 2nd half covers June to December.
        Livewire::test(ListPayrollRuns::class)
            ->callAction('thirteenth_month', data: ['year' => 2026, 'half' => 2, 'pay_date' => '2026-12-18'])->assertHasNoActionErrors();
        $run = PayrollRun::query()->where('type', 'thirteenth_month')->sole();
        $this->assertSame(['13th month pay 2026, 2nd half (Jun-Dec)', '2026-06-01', '2026-12-31', '2026-12-18'],
            [$run->label, $run->period_from->toDateString(), $run->period_to->toDateString(), $run->pay_date->toDateString()]);

        // Ana: 12 cut-offs projected at 12,500, December's from payroll (less 1,221.27 late and leave without pay).
        $ana = $run->lines()->where('employee_id', $this->ana->id)->sole();
        $this->assertEquals([14481.56, 0, 0, 0, 14481.56], [$ana->basic, $ana->sss_ee, $ana->philhealth_ee, $ana->withholding_tax, $ana->net]);
        $this->assertEquals([173778.73, 23778.73, 150000.0, 2, 12], array_values(array_intersect_key($ana->details['thirteenth_month'],
            array_flip(['basic_earned', 'from_payroll', 'projected', 'payroll_cutoffs', 'projected_cutoffs']))));
        // Carla, hired in October: 6 cut-offs of 12,000. Ben, hourly: only the pay he earned (4 hours in December).
        $this->assertEquals(6000, (float) $run->lines()->where('employee_id', $carla->id)->value('basic'));
        $this->assertEquals(116.67, (float) $run->lines()->where('employee_id', $this->ben->id)->value('basic'));
        $this->expectValidation(fn () => $service->generateThirteenthMonth(2026, 2), 'already a 13th month payroll for 2026, 2nd half (Jun-Dec)');

        // The 1st half covers January to May (paid by default at the end of May): Ana's 10 cut-offs projected; Carla
        // wasn't hired yet.
        $first = $service->generateThirteenthMonth(2026, 1);
        $this->assertSame(['13th month pay 2026, 1st half (Jan-May)', '2026-05-31', '2026-05-31'],
            [$first->label, $first->period_to->toDateString(), $first->pay_date->toDateString()]);
        $this->assertEquals(10416.67, (float) $first->lines()->where('employee_id', $this->ana->id)->value('basic'));
        $this->assertFalse($first->lines()->where('employee_id', $carla->id)->exists());

        // The year's tax exemption is shared: above it, the excess is taxed at the employee's bracket. The 1st half
        // (10,416.67) fits in 20,000; the 2nd half gets the 9,583.33 left, so 4,898.23 of it is taxed.
        app(PayrollRateService::class)->save('general', '2026-01-01', [...app(PayrollRateService::class)->get('general'), 'thirteenth_month_exempt' => 20000]);
        $service = app(PayrollService::class); // a new request: rates are read once per request
        $service->recompute($first);
        $this->assertEquals(0, (float) $first->lines()->where('employee_id', $this->ana->id)->value('withholding_tax'));
        $service->recompute($run);
        $ana->refresh();
        $this->assertEquals([9583.33, 4898.23, 734.73, 13746.83], [$ana->details['thirteenth_month']['exempt'], $ana->details['taxable'], (float) $ana->withholding_tax, (float) $ana->net]);

        $this->get(PayrollRunResource::getUrl('view', ['record' => $run]))->assertOk()->assertSee('13th month pay (PD 851)')
            ->assertSee('June to December 2026');
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewPayrollRun::class])
            ->assertSee('14,481.56')->assertSee('1/12 of ₱173,778.73');
        $this->get(route('payroll-documents.payslip', $ana))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Posted to Employee Benefits.
        $service->post($run, $this->userWithRole('accountant'));
        $entry = JournalEntry::query()->with('lines')->where('source_type', 'payroll_run')->where('source_id', $run->id)->sole();
        $benefits = ChartAccount::query()->where('system_key', 'thirteenth_month_expense')->sole();
        $this->assertEquals(round((float) $run->lines()->sum('gross'), 2), (float) $entry->lines->firstWhere('chart_account_id', $benefits->id)->debit);
        $this->assertEquals(round($entry->lines->sum('debit'), 2), round($entry->lines->sum('credit'), 2));
    }

    public function test_employees_see_their_own_posted_payslips(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $service = app(PayrollService::class);
        $posted = $service->generate(2026, 12, 1);
        $draft = $service->generate(2026, 12, 2);
        $service->post($posted, $this->userWithRole('accountant'));
        $teacher = $this->userWithRole('teacher');
        $this->ana->update(['user_id' => $teacher->id]);
        $own = fn (PayrollRun $run, Employee $employee) => $run->lines()->where('employee_id', $employee->id)->sole();

        // Only her posted payslip; the 2nd cut-off is still a draft.
        $this->actingAs($teacher);
        $this->get('/admin')->assertSee('My Payslips')->assertDontSee('Payroll Runs');
        $this->get(MyPayslips::getUrl())->assertOk()->assertSee('Santos, Ana')->assertSee('12,149.47');
        Livewire::test(MyPayslips::class)->assertCanSeeTableRecords([$own($posted, $this->ana)])
            ->assertCanNotSeeTableRecords([$own($draft, $this->ana), $own($posted, $this->ben)])
            ->assertSee('December 2026, 1st cut-off');
        $this->get(route('payroll-documents.payslip', $own($posted, $this->ana)))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('payroll-documents.payslip', $own($draft, $this->ana)))->assertForbidden();
        $this->get(route('payroll-documents.payslip', $own($posted, $this->ben)))->assertForbidden();
        $this->get(route('payroll-documents.payslips', $posted))->assertForbidden();
        $this->get(PayrollRunResource::getUrl())->assertForbidden();

        // A login with no employee record sees nothing.
        $this->actingAs($this->userWithRole('cashier'));
        Livewire::test(MyPayslips::class)->assertCountTableRecords(0)->assertSee('isn\'t linked to an employee record');
    }

    public function test_bank_payroll_file(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $this->ana->update(['bank_account_no' => '0012-3456 789']);
        $run = app(PayrollService::class)->generate(2026, 12, 1);
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertActionHidden('bank_file');
        $this->get(route('payroll-documents.bank-file', $run))->assertNotFound(); // drafts can't be paid
        app(PayrollService::class)->post($run, $this->userWithRole('accountant'));

        // Ana is credited (leading zeros kept); Ben has no account and is listed for cash or cheque.
        $file = app(BankFileService::class)->build($run->refresh());
        $this->assertSame([['00123456789', 'Santos', 12149.47]], $file['credits']->map(fn ($c) => [$c['account_no'], $c['last_name'], $c['amount']])->all());
        $this->assertSame(['Reyes, Ben'], $file['excluded']->pluck('name')->all());
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertActionVisible('bank_file')
            ->mountAction('bank_file')->assertActionMounted('bank_file');

        $csv = $this->get(route('payroll-documents.bank-file', ['run' => $run, 'format' => 'csv']))->assertOk();
        $this->assertStringContainsString('bank-payroll-2026-12-1.csv', $csv->headers->get('content-disposition'));
        $content = $csv->streamedContent() ?: file_get_contents($csv->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('"1","00123456789","', $content);
        $this->assertStringContainsString('"12149.47"', $content);
        $this->assertStringNotContainsString('Reyes', $content);
        $xlsx = $this->get(route('payroll-documents.bank-file', $run))->assertOk();
        $this->assertStringContainsString('bank-payroll-2026-12-1.xlsx', $xlsx->headers->get('content-disposition'));
        $book = IOFactory::load($xlsx->baseResponse->getFile()->getPathname());
        $credits = $book->getSheetByName('Payroll credits');
        $this->assertSame(['00123456789', 's', 12149.47], [$credits->getCell('B2')->getValue(), $credits->getCell('B2')->getDataType(), $credits->getCell('G2')->getValue()]);
        $this->assertSame('Reyes, Ben', $book->getSheetByName('Summary')->getCell('B9')->getValue());
        $this->assertSame(2, Audit::query()->where('event', 'bank_file_exported')->where('auditable_id', $run->id)->count());

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(route('payroll-documents.bank-file', $run))->assertForbidden();
    }

    private function expectValidation(callable $call, string $message): void
    {
        try {
            $call();
            $this->fail("Expected: {$message}");
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, collect($e->errors())->flatten()->first());
        }
    }
}
