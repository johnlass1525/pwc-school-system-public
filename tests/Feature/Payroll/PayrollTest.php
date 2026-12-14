<?php

namespace Tests\Feature\Payroll;

use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Services\AttendanceService;
use App\Modules\Payroll\Filament\Pages\RemittanceReports;
use App\Modules\Payroll\Filament\Resources\PayItems\PayItemResource;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\RelationManagers\LinesRelationManager;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\ContributionService;
use App\Modules\Payroll\Services\PayrollService;
use App\Modules\Payroll\Services\RemittanceService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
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
            ->assertSee('Santos, Ana')->assertSee('12,149.47')->assertTableActionVisible('adjust', $line);
        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])->assertActionVisible('recompute')->assertActionHidden('post');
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
