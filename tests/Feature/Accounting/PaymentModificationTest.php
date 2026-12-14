<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\PaymentModification as ModificationPage;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentModification;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PaymentModificationService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Fee maintenance > Payment modification: correcting encoded ORs. */
class PaymentModificationTest extends RegistrarTestCase
{
    private Enrollment $enrollment;

    private Term $secondSem;

    private PaymentScheme $scheme;

    private Payment $account;

    private Payment $downpayment;

    private PaymentModificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('accountant'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);
        $this->secondSem = $this->year->terms()->create(['type' => TermType::SecondSemester, 'enrollment_open' => true]);
        $this->enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);

        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Tuition, 'name' => 'Tuition', 'basis' => FeeBasis::PerUnit, 'amount' => 1000, 'department' => Department::College]);
        $this->scheme = PaymentScheme::query()->create(['school_year_id' => $this->year->id, 'name' => 'Installment', 'tuition_discount_percent' => 0, 'downpayment' => 0,
            'installments' => [['label' => 'Prelim', 'percent' => 1], ['label' => 'Finals', 'percent' => 1]], 'is_active' => true]);
        app(AssessmentService::class)->assess($this->enrollment, $this->scheme); // 3 units = 3,000

        $cash = fn (string $or) => ['or_no' => $or, 'paid_on' => today()->subDay()->toDateString(), 'method' => PaymentMethod::Cash->value];
        $this->account = app(PaymentService::class)->record($student, $cash('A-1'), 1000, $this->firstSem->id);
        $this->downpayment = app(PaymentService::class)->record($student, $cash('D-1'), 500, $this->secondSem->id);
        $this->service = app(PaymentModificationService::class);
    }

    private function refused(callable $change, string $field): void
    {
        try {
            $change();
            $this->fail("Change should be refused ({$field}).");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_each_correction_is_applied_and_logged(): void
    {
        $line = $this->account->lines->sole();
        $ledger = app(LedgerService::class);

        // Amount: may go over the balance (a negative balance); the OR total follows.
        $this->refused(fn () => $this->service->changeAmount($this->account, $line, 0, 'Encoded wrong amount'), 'amount');
        $this->assertSame('3500.00', $this->service->changeAmount($this->account, $line, 3500, 'Encoded 1,000 instead of 3,500')->total);
        $this->assertSame(-500.0, $ledger->balance($this->enrollment));
        $this->assertSame('1500.00', $this->service->changeAmount($this->account, $line, 1500, 'Encoded 1,000 instead of 1,500')->total);
        $this->assertSame(1500.0, $ledger->balance($this->enrollment));

        // Date: not in the future.
        $this->refused(fn () => $this->service->changeDate($this->account, today()->addDay()->toDateString(), 'Wrong date encoded'), 'paid_on');
        $this->assertSame(today()->subDays(3)->toDateString(), $this->service->changeDate($this->account, today()->subDays(3)->toDateString(), 'Wrong date encoded')->paid_on->toDateString());

        // OR number: the downpayment operation only for downpayment ORs; numbers stay unique.
        $this->refused(fn () => $this->service->changeOrNo($this->account, 'A-2', 'Wrong OR booklet', downpaymentOnly: true), 'or_no');
        $this->refused(fn () => $this->service->changeOrNo($this->downpayment, 'A-1', 'Wrong OR booklet', downpaymentOnly: true), 'or_no');
        $this->assertSame('D-2', $this->service->changeOrNo($this->downpayment, 'D-2', 'Wrong OR booklet', downpaymentOnly: true)->or_no);
        $this->assertSame('A-9', $this->service->changeOrNo($this->account, 'A-9', 'Wrong OR booklet')->or_no);

        // Payment info and schedule.
        $this->refused(fn () => $this->service->changePaymentInfo($this->account, ['method' => 'check'], 'Was paid by check'), 'check_no');
        $paid = $this->service->changePaymentInfo($this->account, ['method' => 'check', 'check_no' => '00123', 'bank' => 'BPI'], 'Was paid by check');
        $this->assertSame([PaymentMethod::Check, '00123', 'BPI'], [$paid->method, $paid->check_no, $paid->bank]);
        $this->assertContains('Prelim', $this->service->scheduleOptions($this->account));
        $this->assertSame('Prelim', $this->service->changeSchedule($this->account, 'Prelim', 'For the prelim installment')->schedule);

        // School year / term: the 2nd-semester downpayment moved to the 1st semester account.
        $dp = $this->downpayment->lines->sole();
        $moved = $this->service->changeTerm($this->downpayment, $dp, $this->firstSem, 'Paid for the wrong semester')->lines->sole();
        $this->assertSame([LineKind::Account, $this->enrollment->id, $this->firstSem->id], [$moved->kind, $moved->enrollment_id, $moved->term_id]);
        $this->assertSame(1000.0, $ledger->balance($this->enrollment));

        // Payment mode: installment -> full payment re-assesses the term.
        $this->service->changeMode($this->enrollment, null, 'Student chose full payment', $this->account);
        $this->assertNull($this->enrollment->assessment()->first()->payment_scheme_id);

        // Every change needs a reason; cancelled ORs can't be changed.
        $this->refused(fn () => $this->service->changeDate($this->account, today()->toDateString(), ''), 'reason');
        app(PaymentService::class)->cancel($this->account, 'Duplicate');
        $this->refused(fn () => $this->service->changeDate($this->account->fresh(), today()->toDateString(), 'Wrong date'), 'reason');

        $this->assertSame(['amount', 'amount', 'date', 'or_no_downpayment', 'or_no', 'payment_info', 'schedule', 'term', 'mode'],
            PaymentModification::query()->orderBy('id')->pluck('operation')->all());
        $this->assertEquals(['amount' => 1000, 'line' => 'Tuition', 'total' => 1000], PaymentModification::query()->first()->old_values);
    }

    public function test_page_and_access(): void
    {
        Livewire::withQueryParams(['or' => 'A-1'])->test(ModificationPage::class)
            ->assertSee('Change amount paid')
            ->assertSee('Change payment school year information')
            ->callAction('changeDate', data: ['paid_on' => today()->subDays(2)->toDateString(), 'reason' => 'Wrong date encoded'])
            ->assertHasNoActionErrors()
            ->assertSee('Wrong date encoded');

        Livewire::withQueryParams(['or' => 'A-1'])->test(ModificationPage::class)
            ->callAction('changeAmount', data: ['amount' => 1500, 'reason' => 'Encoded 1,000 instead of 1,500'])
            ->assertHasNoActionErrors()
            ->assertNotified('Amount paid changed');
        $this->assertSame('1500.00', $this->account->fresh()->total);

        $this->assertSame(today()->subDays(2)->toDateString(), $this->account->fresh()->paid_on->toDateString());

        $this->actingAs($this->userWithRole('cashier'));
        $this->get(ModificationPage::getUrl())->assertForbidden();
    }
}
