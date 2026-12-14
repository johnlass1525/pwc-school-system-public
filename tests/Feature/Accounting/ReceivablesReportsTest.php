<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\Receivables\PromissoryNoteMonitoring;
use App\Modules\Accounting\Filament\Pages\Receivables\ReceivablesSummary;
use App\Modules\Accounting\Filament\Pages\Receivables\StatementsOfAccount;
use App\Modules\Accounting\Filament\Pages\Receivables\StudentsWithBalances;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Models\PromissoryNote;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounting\Services\ReceivablesService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Receivables reports: summary, aging of unpaid installments, statements of account, promissory note monitoring. */
class ReceivablesReportsTest extends RegistrarTestCase
{
    private Enrollment $owing;

    private Enrollment $paid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('accountant'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $fee = fn (FeeCategory $category, string $name, float $amount, FeeBasis $basis = FeeBasis::Fixed) => Fee::query()->create([
            'school_year_id' => $this->year->id, 'category' => $category, 'name' => $name, 'basis' => $basis, 'amount' => $amount, 'department' => Department::College]);
        $fee(FeeCategory::Tuition, 'Tuition', 1000, FeeBasis::PerUnit); // 3 units = 3,000
        $fee(FeeCategory::Miscellaneous, 'Library', 500);
        $fee(FeeCategory::OtherCharge, 'ID', 200); // 3,700 in all

        $enroll = function (string $last) use ($bsit, $curriculum) {
            $student = Student::factory()->create(['last_name' => $last, 'curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);

            return app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);
        };
        $this->owing = $enroll('Abad');
        $this->paid = $enroll('Bautista');

        // Downpayment 1,000 (due on assessment), prelim 1,350 due 45 days ago, finals 1,350 due in 20 days.
        $scheme = PaymentScheme::query()->create(['school_year_id' => $this->year->id, 'name' => 'Installment', 'tuition_discount_percent' => 0, 'downpayment' => 1000,
            'installments' => [['label' => 'Prelim', 'percent' => 50, 'due_on' => today()->subDays(45)->toDateString()], ['label' => 'Finals', 'percent' => 50, 'due_on' => today()->addDays(20)->toDateString()]],
            'is_active' => true]);
        app(AssessmentService::class)->assess($this->owing, $scheme);
        app(AssessmentService::class)->assess($this->paid, null);

        $pay = fn (Enrollment $e, string $or, float $amount, int $daysAgo = 0) => app(PaymentService::class)->record($e->student,
            ['or_no' => $or, 'paid_on' => today()->subDays($daysAgo)->toDateString(), 'method' => PaymentMethod::Cash->value], $amount, $this->firstSem->id);
        $pay($this->owing, 'R-1', 1500, 1); // the downpayment and 500 of the prelim
        $pay($this->paid, 'R-2', 3700);
        FeeAdjustment::query()->create(['enrollment_id' => $this->owing->id, 'type' => AdjustmentType::Charge, 'description' => 'Lost ID', 'amount' => 100, 'adjusted_on' => today()]);
    }

    public function test_accounts_are_aged_by_installment_due_date_and_match_the_ledger(): void
    {
        $receivables = app(ReceivablesService::class);
        $accounts = $receivables->accounts(['term_id' => $this->firstSem->id]);
        $this->assertCount(2, $accounts);

        $owing = $accounts->firstWhere(fn ($a) => $a['enrollment']->is($this->owing));
        $this->assertSame(app(LedgerService::class)->balance($this->owing), $owing['balance']);
        $this->assertSame(2300.0, $owing['balance']); // 3,700 + 100 - 1,500
        $this->assertSame(['not_due' => 1350.0, 'd0_30' => 100.0, 'd31_60' => 850.0, 'd61_90' => 0.0, 'over_90' => 0.0], $owing['aging']);
        $this->assertSame(950.0, $owing['overdue']);
        $this->assertSame(today()->addDays(20)->toDateString(), $owing['next_due']->toDateString());

        // Summary by department: 7,500 receivable (3,700 + 100 + 3,700), 5,200 collected.
        $summary = $receivables->summary($accounts, 'department');
        $this->assertSame(['College'], $summary['groups']->pluck('label')->all());
        $this->assertSame([7500.0, 5200.0, 2300.0, 950.0, 69.3, 1, 2], [$summary['total']['receivable'], $summary['total']['paid'], $summary['total']['balance'],
            $summary['total']['overdue'], $summary['total']['collected_percent'], $summary['total']['with_balance'], $summary['total']['accounts']]);

        // Students with balances: only the account that owes; overdue only keeps it.
        $balances = ReceivablesService::balancesReport(['term_id' => $this->firstSem->id, 'overdue_only' => true]);
        $this->assertSame([$this->owing->id], $balances['accounts']->map(fn ($a) => $a['enrollment']->id)->all());

        // Statement: due now = the unpaid prelim + the added charge; the finals is not yet due.
        $statement = $receivables->statement($owing);
        $this->assertSame([2300.0, 950.0, 0.0], [$statement['total_due'], $statement['due_now'], $statement['old_accounts']]);
        $this->assertSame(['R-1'], $statement['payments']->map(fn ($l) => $l->payment->or_no)->all());
    }

    public function test_promissory_notes_are_monitored(): void
    {
        $note = fn (Enrollment $e, string $no, float $amount, int $days) => PromissoryNote::query()->create(['pn_no' => $no, 'student_id' => $e->student_id,
            'term_id' => $this->firstSem->id, 'amount' => $amount, 'promised_on' => today()->addDays($days), 'reason' => 'Payday', 'approved_by' => 'Finance']);
        $note($this->owing, 'PN-1', 500, 3);
        $note($this->owing, 'PN-2', 400, -2);
        $note($this->paid, 'PN-3', 100, 30);

        $status = fn () => app(ReceivablesService::class)->promissoryNotes()->mapWithKeys(fn ($n) => [$n['note']->pn_no => $n['status']])->all();
        $this->assertSame(['PN-2' => 'Overdue', 'PN-1' => 'Due this week', 'PN-3' => 'Kept'], $status()); // PN-3: fully paid

        app(PaymentService::class)->record($this->owing->student, ['or_no' => 'R-3', 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash->value], 500, $this->firstSem->id);
        $this->assertSame(['PN-2' => 'Kept', 'PN-1' => 'Kept', 'PN-3' => 'Kept'], $status());
    }

    public function test_pages_printouts_and_access(): void
    {
        foreach ([ReceivablesSummary::class, StudentsWithBalances::class, StatementsOfAccount::class, PromissoryNoteMonitoring::class] as $page) {
            $this->get($page::getUrl())->assertOk();
        }
        $this->get('/admin')->assertSeeInOrder(['Fees &amp; Assessment', 'Receivables', 'Receivables Summary', 'Students with Balances', 'Statements of Account',
            'Promissory Note Monitoring'], false);

        Livewire::test(ReceivablesSummary::class)->fillForm(['group_by' => 'program'])->assertSee('BSIT')->assertSee('7,500.00')->assertSee('69.3%');
        Livewire::test(StudentsWithBalances::class)->assertSee($this->owing->student->student_no)->assertDontSee($this->paid->student->student_no)->assertSee('850.00');
        Livewire::test(StatementsOfAccount::class)->assertSee($this->owing->student->student_no)
            ->fillForm(['with_balance' => false])->assertSee($this->paid->student->student_no);

        $term = ['term_id' => $this->firstSem->id];
        foreach ([route('receivables-documents.summary', $term + ['group_by' => 'section']), route('receivables-documents.balances', $term),
            route('receivables-documents.statements', $term + ['with_balance' => 1]), route('receivables-documents.statement', $this->owing),
            route('receivables-documents.promissory-notes')] as $url) {
            $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        // Cashiers follow up balances and print statements; the summary is for the accountant and school head.
        $this->actingAs($this->userWithRole('cashier'));
        $this->get(StatementsOfAccount::getUrl())->assertOk();
        $this->get(route('receivables-documents.statement', $this->owing))->assertOk();
        $this->get(ReceivablesSummary::getUrl())->assertForbidden();
        $this->get(route('receivables-documents.summary'))->assertForbidden();
    }
}
