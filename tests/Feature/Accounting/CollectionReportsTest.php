<?php

namespace Tests\Feature\Accounting;

use App\Filament\Dashboard;
use App\Filament\Widgets\AccountingStatsWidget;
use App\Filament\Widgets\BalancesFollowUpWidget;
use App\Filament\Widgets\CollectionsTrendChart;
use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\Collections\CollectionsByFeeType;
use App\Modules\Accounting\Filament\Pages\Collections\CollectionSummary;
use App\Modules\Accounting\Filament\Pages\Collections\DiscountsAndScholarships;
use App\Modules\Accounting\Filament\Pages\Collections\OrRegister;
use App\Modules\Accounting\Filament\Pages\DailyCashCollection;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\CollectionReportService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Collection reports (summary, by fee type, OR register, discounts and scholarships) and the dashboard widgets. */
class CollectionReportsTest extends RegistrarTestCase
{
    private Enrollment $abad;

    private Enrollment $bautista;

    /** @var array{from: string, to: string} */
    private array $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('accountant'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $fee = fn (FeeCategory $category, string $name, float $amount, FeeBasis $basis = FeeBasis::Fixed) => Fee::query()->create([
            'school_year_id' => $this->year->id, 'category' => $category, 'name' => $name, 'basis' => $basis, 'amount' => $amount, 'department' => Department::College]);
        $fee(FeeCategory::Tuition, 'Tuition', 1000, FeeBasis::PerUnit);
        $fee(FeeCategory::Miscellaneous, 'Library', 500);

        $enroll = function (string $last) use ($bsit, $curriculum) {
            $student = Student::factory()->create(['last_name' => $last, 'curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);

            return app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);
        };
        $this->abad = $enroll('Abad');
        $this->bautista = $enroll('Bautista');
        $cash = PaymentScheme::query()->create(['school_year_id' => $this->year->id, 'name' => 'Cash', 'tuition_discount_percent' => 10, 'downpayment' => 0,
            'installments' => [['label' => 'Full', 'percent' => 100]], 'is_active' => true]);
        app(AssessmentService::class)->assess($this->abad, $cash); // 3,500 less 300
        app(AssessmentService::class)->assess($this->bautista, null);
        FeeAdjustment::query()->create(['enrollment_id' => $this->bautista->id, 'type' => AdjustmentType::Scholarship, 'description' => 'Academic scholarship',
            'percent' => 50, 'amount' => 500, 'adjusted_on' => today()]);

        $pay = fn (Enrollment $e, string $or, float $amount, int $daysAgo = 0, array $items = []) => app(PaymentService::class)->record($e->student,
            ['or_no' => $or, 'paid_on' => today()->subDays($daysAgo)->toDateString(), 'method' => PaymentMethod::Cash->value], $amount, $this->firstSem->id, $items);
        $pay($this->abad, '0000101', 1000, 40);
        $pay($this->bautista, '0000102', 2000, 0, [['description' => 'Book: Programming 1', 'amount' => 300]]);
        $pay($this->abad, '0000104', 500); // 0000103 never issued
        app(PaymentService::class)->cancel($pay($this->bautista, '0000105', 200), 'Wrong amount');
        $this->period = ['from' => today()->subDays(60)->toDateString(), 'to' => today()->toDateString()];
    }

    public function test_collection_reports(): void
    {
        $reports = app(CollectionReportService::class);

        $byMonth = $reports->summary([...$this->period, 'group_by' => 'month']);
        $this->assertCount(2, $byMonth['rows']);
        $this->assertSame([3, 3800.0, 3800.0, 1, 200.0], [$byMonth['total']['ors'], $byMonth['total']['total'], $byMonth['total']['by_method']['cash'],
            $byMonth['cancelled'], $byMonth['cancelled_amount']]);
        $this->assertSame([3800.0], $reports->summary([...$this->period, 'group_by' => 'cashier'])['rows']->pluck('total')->all()); // one cashier

        $types = $reports->byFeeType($this->period);
        $this->assertSame([3500.0, 0.0, 300.0], array_column($types['sections'], 'total'));
        $this->assertSame(['Book: Programming 1'], $types['sections'][2]['rows']->pluck('label')->all());
        $this->assertSame(3800.0, $types['total']);

        $register = $reports->register($this->period);
        $this->assertSame(['0000101', '0000102', '0000104', '0000105'], $register['payments']->pluck('or_no')->all());
        $this->assertSame([3, 1, 3800.0, ['0000103'], 1], [$register['valid'], $register['cancelled'], $register['total'], $register['gaps'], $register['gap_count']]);

        $discounts = $reports->discounts(['term_id' => $this->firstSem->id]);
        $this->assertSame(['Academic scholarship' => 500.0, 'Payment scheme: Cash' => 300.0], $discounts['groups']->pluck('amount', 'label')->all());
        $this->assertSame([800.0, 2], [$discounts['total'], $discounts['students']]);

        $this->assertSame(2800.0, array_values($reports->perMonth(6))[5]); // this month: ORs 102 and 104
    }

    public function test_pages_printouts_dashboard_and_access(): void
    {
        foreach ([DailyCashCollection::class, CollectionSummary::class, CollectionsByFeeType::class, OrRegister::class, DiscountsAndScholarships::class] as $page) {
            $this->get($page::getUrl())->assertOk();
        }
        $this->get('/admin')->assertSeeInOrder(['Collections', 'Daily cash collection', 'Collection Summary', 'Collections by Fee Type', 'OR Register',
            'Discounts &amp; Scholarships', 'Receivables'], false);

        Livewire::test(OrRegister::class)->fillForm($this->period)->assertSee('0000103')->assertSee('Wrong amount');
        Livewire::test(CollectionSummary::class)->fillForm([...$this->period, 'group_by' => 'method'])->assertSee('3,800.00');
        Livewire::test(DiscountsAndScholarships::class)->assertSee('Academic scholarship')->assertSee($this->abad->student->student_no);

        foreach ([route('collection-documents.summary', $this->period + ['group_by' => 'day']), route('collection-documents.fee-types', $this->period),
            route('collection-documents.register', $this->period), route('collection-documents.discounts', ['term_id' => $this->firstSem->id])] as $url) {
            $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        }

        // Dashboard: collections and receivables for the accountant.
        // (Widgets load after the page, so each is rendered on its own.)
        $this->assertSame([AccountingStatsWidget::class, CollectionsTrendChart::class, BalancesFollowUpWidget::class],
            array_values(array_intersect(array_values((new Dashboard)->getVisibleWidgets()), [AccountingStatsWidget::class, CollectionsTrendChart::class, BalancesFollowUpWidget::class])));
        Livewire::test(AccountingStatsWidget::class)->assertSee('Collected today')->assertSee('2,800.00')->assertSee('Receivable balance')
            ->assertSee('Not yet assessed')->assertSee('Promissory notes due');
        Livewire::test(CollectionsTrendChart::class)->assertOk();
        Livewire::test(BalancesFollowUpWidget::class)->assertSee('Balances to follow up')->assertSee($this->abad->student->full_name);

        // Administrators see the dashboard figures too.
        $this->actingAs($this->userWithRole('super_admin'));
        $this->assertTrue(AccountingStatsWidget::canView() && CollectionsTrendChart::canView() && BalancesFollowUpWidget::canView());

        // Cashiers: collection summary and OR register, no fee type or discounts report; no money figures on the dashboard.
        $this->actingAs($this->userWithRole('cashier'));
        $this->get(OrRegister::getUrl())->assertOk();
        $this->get(CollectionsByFeeType::getUrl())->assertForbidden();
        $this->get(route('collection-documents.discounts'))->assertForbidden();

        // Only administrators and accounting see the dashboard's collection figures: not cashiers, the school head or the registrar.
        foreach (['cashier', 'school_head', 'registrar'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->assertFalse(AccountingStatsWidget::canView() || CollectionsTrendChart::canView() || BalancesFollowUpWidget::canView(), $role);
            $this->get('/admin')->assertOk();
        }
        $this->assertSame(4, Payment::query()->count());
    }
}
