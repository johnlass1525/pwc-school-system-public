<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\Books\BalanceSheet;
use App\Modules\Accounting\Filament\Pages\Books\GeneralLedger;
use App\Modules\Accounting\Filament\Pages\Books\IncomeStatement;
use App\Modules\Accounting\Filament\Pages\Books\TrialBalance;
use App\Modules\Accounting\Filament\Resources\ChartAccounts\ChartAccountResource;
use App\Modules\Accounting\Filament\Resources\ChartAccounts\Pages\ManageChartAccounts;
use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Modules\Accounting\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Modules\Accounting\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Modules\Accounting\Filament\Resources\JournalEntries\Pages\ViewJournalEntry;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\BooksPostingService;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\JournalService;
use App\Modules\Accounting\Services\PaymentModificationService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Books of accounts: automatic postings from assessments, ORs and fee adjustments, and manual journal entries. */
class BooksOfAccountsTest extends RegistrarTestCase
{
    private Enrollment $enrollment;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('accountant'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $this->student = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);
        $this->enrollment = app(EnrollmentService::class)->enroll($this->student, $this->firstSem, $this->level('COL1'), $bsit);

        $fee = fn (FeeCategory $category, string $name, float $amount, FeeBasis $basis = FeeBasis::Fixed) => Fee::query()->create([
            'school_year_id' => $this->year->id, 'category' => $category, 'name' => $name, 'basis' => $basis, 'amount' => $amount, 'department' => Department::College]);
        $fee(FeeCategory::Tuition, 'Tuition', 1000, FeeBasis::PerUnit); // 3 units = 3,000
        $fee(FeeCategory::Miscellaneous, 'Library', 500);
        $fee(FeeCategory::OtherCharge, 'ID', 200);
    }

    /** @return array<string, float> account code => balance (debit - credit) of every posted line */
    private function balances(): array
    {
        return JournalLine::query()->with('account')->get()->groupBy(fn (JournalLine $l) => $l->account->code)
            ->map(fn ($lines) => round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2))
            ->filter(fn (float $v) => $v != 0)->sortKeys()->all();
    }

    public function test_assessment_payment_and_adjustment_post_balanced_entries(): void
    {
        $scheme = PaymentScheme::query()->create(['school_year_id' => $this->year->id, 'name' => 'Cash', 'tuition_discount_percent' => 10, 'downpayment' => 0,
            'installments' => [['label' => 'Full', 'percent' => 100]], 'is_active' => true]);
        app(AssessmentService::class)->assess($this->enrollment, $scheme);

        // Assessment: Dr AR 3,400 + Dr scheme discount 300 = Cr tuition 3,000 + misc 500 + other charges 200.
        $this->assertSame(['1110' => 3400.0, '4010' => -3000.0, '4020' => -500.0, '4030' => -200.0, '4110' => 300.0], $this->balances());
        $this->assertSame($this->student->id, JournalLine::query()->whereHas('account', fn ($q) => $q->where('code', '1110'))->value('student_id'));

        // Re-assessing to the same amounts doesn't post again.
        app(AssessmentService::class)->assess($this->enrollment, $scheme);
        $this->assertSame(1, JournalEntry::query()->count());

        // OR: 1,000 on account plus a 150 book sale, by check.
        $payment = app(PaymentService::class)->record($this->student, ['or_no' => 'B-1', 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Check->value,
            'check_no' => '123', 'bank' => 'BPI'], 1000, $this->firstSem->id, [['description' => 'Book', 'amount' => 150]]);
        $this->assertSame(['1015' => 1150.0, '1110' => 2400.0, '4010' => -3000.0, '4020' => -500.0, '4030' => -200.0, '4040' => -150.0, '4110' => 300.0], $this->balances());

        // Scholarship 500: Dr Scholarships Granted, Cr AR.
        $adjustment = FeeAdjustment::query()->create(['enrollment_id' => $this->enrollment->id, 'type' => AdjustmentType::Scholarship, 'description' => 'Academic',
            'amount' => 500, 'adjusted_on' => today()->toDateString(), 'adjusted_by' => auth()->id()]);
        $this->assertSame(1900.0, $this->balances()['1110']);
        $this->assertSame(500.0, $this->balances()['4130']);

        // Changing the OR amount reverses its entry and posts the corrected one; the books stay balanced.
        app(PaymentModificationService::class)->changeAmount($payment, $payment->lines->firstWhere('kind.value', 'account'), 800, 'Encoded wrong amount');
        $this->assertSame(2100.0, $this->balances()['1110']);
        $this->assertSame(950.0, $this->balances()['1015']);
        $this->assertSame(1, JournalEntry::query()->where('source_type', 'payment')->where('kind', 'reversal')->count());

        // Cancelling the OR and deleting the adjustment take them out of the books.
        app(PaymentService::class)->cancel($payment->fresh(), 'Wrong student');
        $adjustment->delete();
        $this->assertSame(['1110' => 3400.0, '4010' => -3000.0, '4020' => -500.0, '4030' => -200.0, '4110' => 300.0], $this->balances());
        $this->assertSame(0.0, round((float) JournalLine::query()->sum('debit') - (float) JournalLine::query()->sum('credit'), 2));

        // Running the full sync again changes nothing.
        $entries = JournalEntry::query()->count();
        app(BooksPostingService::class)->syncAll();
        $this->assertSame($entries, JournalEntry::query()->count());
    }

    public function test_manual_entries_must_balance_and_are_reversed_not_edited(): void
    {
        $utilities = ChartAccount::query()->where('code', '5100')->value('id');
        $bank = ChartAccount::query()->where('code', '1020')->value('id');
        $journal = app(JournalService::class);

        try {
            $journal->post(['entry_date' => today()->toDateString(), 'description' => 'Electric bill'], [
                ['chart_account_id' => $utilities, 'debit' => 5000], ['chart_account_id' => $bank, 'credit' => 4000]]);
            $this->fail('An unbalanced entry should be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }

        $entry = $journal->post(['entry_date' => today()->toDateString(), 'description' => 'Electric bill'], [
            ['chart_account_id' => $utilities, 'debit' => 5000], ['chart_account_id' => $bank, 'credit' => 5000]]);
        $this->assertMatchesRegularExpression('/^JE-\d{4}-000001$/', $entry->entry_no);

        $reversal = $journal->reverse($entry, today()->toDateString(), 'Wrong account');
        $this->assertTrue($entry->fresh()->isReversed());
        $this->assertSame($entry->id, $reversal->reverses_id);
        $this->assertSame([], $this->balances());
    }

    public function test_books_pages_and_reports(): void
    {
        $scheme = PaymentScheme::query()->create(['school_year_id' => $this->year->id, 'name' => 'Full', 'tuition_discount_percent' => 0, 'downpayment' => 0,
            'installments' => [['label' => 'Full', 'percent' => 100]], 'is_active' => true]);
        app(AssessmentService::class)->assess($this->enrollment, $scheme); // 3,700
        app(PaymentService::class)->record($this->student, ['or_no' => 'C-1', 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash->value], 1200, $this->firstSem->id);

        foreach ([ChartAccountResource::getUrl(), JournalEntryResource::getUrl(), JournalEntryResource::getUrl('create'), GeneralLedger::getUrl(),
            TrialBalance::getUrl(), IncomeStatement::getUrl(), BalanceSheet::getUrl()] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin')->assertSeeInOrder(['Fees &amp; Assessment', 'Accounting', 'Chart of Accounts', 'General Journal', 'General Ledger',
            'Trial Balance', 'Income Statement', 'Balance Sheet', 'Enrollment'], false);

        $reports = app(FinancialReportService::class);
        $trial = $reports->trialBalance(today()->toDateString());
        $this->assertSame(3700.0, $trial['debit']); // cash 1,200 + receivable 2,500 = revenue 3,700
        $this->assertSame($trial['debit'], $trial['credit']);
        $income = $reports->incomeStatement(today()->startOfYear()->toDateString(), today()->toDateString());
        $this->assertSame(3700.0, $income['net_income']);
        $sheet = $reports->balanceSheet(today()->toDateString());
        $this->assertSame(3700.0, $sheet['total_asset']); // cash 1,200 + receivable 2,500
        $this->assertTrue($sheet['balanced']);

        $cash = ChartAccount::query()->where('system_key', 'cash_on_hand')->sole();
        Livewire::test(GeneralLedger::class)
            ->fillForm(['chart_account_id' => $cash->id, 'from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()])
            ->assertSee('OR C-1')
            ->assertSee('1,200.00');
        Livewire::test(TrialBalance::class)->assertSee('Balanced.');

        // A manual entry from the General Journal, then reversed.
        Livewire::test(CreateJournalEntry::class)
            ->fillForm(['entry_date' => today()->toDateString(), 'description' => 'Office supplies', 'lines' => [
                ['chart_account_id' => ChartAccount::query()->where('code', '5110')->value('id'), 'debit' => 300, 'credit' => null, 'memo' => null],
                ['chart_account_id' => $cash->id, 'debit' => null, 'credit' => 300, 'memo' => null],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();
        $manual = JournalEntry::query()->where('kind', 'manual')->sole();
        Livewire::test(ViewJournalEntry::class, ['record' => $manual->getRouteKey()])
            ->callAction('reverse', ['date' => today()->toDateString(), 'reason' => 'Duplicate'])
            ->assertNotified();
        $this->assertTrue($manual->fresh()->isReversed());

        // System accounts can't be deleted; cashiers don't see the books.
        $this->assertFalse(ChartAccountResource::canDelete($cash));
        $this->actingAs($this->userWithRole('cashier'));
        $this->get(TrialBalance::getUrl())->assertForbidden();
    }

    public function test_every_accounting_page_prints_a_pdf(): void
    {
        $scheme = PaymentScheme::query()->create(['school_year_id' => $this->year->id, 'name' => 'Full', 'tuition_discount_percent' => 0, 'downpayment' => 0,
            'installments' => [['label' => 'Full', 'percent' => 100]], 'is_active' => true]);
        app(AssessmentService::class)->assess($this->enrollment, $scheme);
        app(PaymentService::class)->record($this->student, ['or_no' => 'P-1', 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash->value], 1000, $this->firstSem->id);
        $entry = JournalEntry::query()->orderBy('id')->firstOrFail();
        $cash = ChartAccount::query()->where('system_key', 'cash_on_hand')->value('id');
        $period = ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()];

        $urls = [
            route('books-documents.chart'), route('books-documents.journal', $period), route('books-documents.voucher', $entry),
            route('books-documents.ledger', ['account' => $cash, ...$period]), route('books-documents.trial-balance', ['as_of' => today()->toDateString()]),
            route('books-documents.income-statement', $period), route('books-documents.balance-sheet'),
        ];
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        // The pages' Print buttons open those PDFs.
        Livewire::test(TrialBalance::class)->assertSeeHtml(e(route('books-documents.trial-balance', ['as_of' => today()->toDateString()])));
        Livewire::test(GeneralLedger::class)->assertSeeHtml(e(route('books-documents.ledger', ['account' => $cash, ...$period])));
        Livewire::test(ManageChartAccounts::class)->assertActionHasUrl('print', route('books-documents.chart'));
        Livewire::test(ViewJournalEntry::class, ['record' => $entry->getRouteKey()])->assertActionHasUrl('print', route('books-documents.voucher', $entry));
        Livewire::test(ListJournalEntries::class)
            ->callAction('print', $period)->assertHasNoActionErrors();

        $this->actingAs($this->userWithRole('cashier'));
        $this->get(route('books-documents.trial-balance'))->assertForbidden();
    }
}
