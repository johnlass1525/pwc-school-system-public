<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\Assessment as AssessmentPage;
use App\Modules\Accounting\Filament\Pages\DailyCashCollection;
use App\Modules\Accounting\Filament\Pages\Payment as PaymentPage;
use App\Modules\Accounting\Filament\Pages\StudentLedger;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageCollegeFees;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\FeeExcludedSubject;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\FeeMaintenanceService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class FeesAssessmentTest extends RegistrarTestCase
{
    private Enrollment $enrollment;

    private PaymentScheme $scheme;

    /**
     * BSIT 1st year, ITCC 001 + GECC 001 (3 units each). GECC 001 is excluded from tuition.
     * Tuition 600/unit for BSIT (500 for other college), library 1,000, lab 1,500 on ITCC 001,
     * athletic 300 set as tuition. Installment scheme: 10% off tuition, 40/30/30.
     */
    private function setUpFees(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $c = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        Subject::query()->update(['units' => 3]);
        $this->enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $c->id]), $this->firstSem, $this->level('COL1'), $bsit);

        $fee = fn (array $attrs) => Fee::query()->create(['school_year_id' => $this->year->id, 'basis' => FeeBasis::Fixed, ...$attrs]);
        $fee(['category' => FeeCategory::Tuition, 'name' => 'Tuition', 'basis' => FeeBasis::PerUnit, 'amount' => 500, 'department' => Department::College]);
        $fee(['category' => FeeCategory::Tuition, 'name' => 'Tuition', 'basis' => FeeBasis::PerUnit, 'amount' => 600, 'department' => Department::College, 'program_id' => $bsit->id]);
        $fee(['category' => FeeCategory::Miscellaneous, 'name' => 'Library fee', 'amount' => 1000]);
        $fee(['category' => FeeCategory::OtherCharge, 'name' => 'Computer laboratory fee', 'basis' => FeeBasis::PerSubject, 'amount' => 1500, 'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id')]);
        $fee(['category' => FeeCategory::OtherCharge, 'name' => 'Science laboratory fee', 'basis' => FeeBasis::PerSubject, 'amount' => 900, 'subject_id' => Subject::query()->create(['code' => 'CHEM 1', 'name' => 'Chemistry', 'department' => Department::College, 'units' => 3])->id]);
        $fee(['category' => FeeCategory::OtherSchoolFee, 'name' => 'Athletic fee', 'amount' => 300, 'counts_as_tuition' => true]);
        $fee(['category' => FeeCategory::SchoolFacilities, 'name' => 'Air-conditioning', 'amount' => 800, 'grade_level_id' => $this->level('G1')->id]);
        $fee(['category' => FeeCategory::Miscellaneous, 'name' => 'Inactive fee', 'amount' => 99, 'is_active' => false]);

        FeeExcludedSubject::query()->create(['school_year_id' => $this->year->id, 'subject_id' => Subject::query()->where('code', 'GECC 001')->value('id'), 'reason' => 'Test']);

        $this->scheme = PaymentScheme::query()->create([
            'school_year_id' => $this->year->id, 'name' => 'Installment', 'tuition_discount_percent' => 10,
            'installments' => [
                ['label' => 'Upon enrollment', 'due_on' => '2026-06-15', 'percent' => 40],
                ['label' => 'Midterm', 'due_on' => '2026-08-15', 'percent' => 30],
                ['label' => 'Finals', 'due_on' => '2026-10-15', 'percent' => 30],
            ],
        ]);
    }

    private function cashData(string $orNo, array $extra = []): array
    {
        return ['or_no' => $orNo, 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash->value, ...$extra];
    }

    public function test_assessment_applies_the_most_specific_fees_and_the_scheme(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->setUpFees();
        $result = app(AssessmentService::class)->compute($this->enrollment, $this->scheme);

        $this->assertSame(3.0, $result['units']); // GECC 001 excluded
        $this->assertSame(
            ['Tuition (3 units × 600.00)' => 1800.0, 'Library fee' => 1000.0, 'Computer laboratory fee (ITCC 001)' => 1500.0, 'Athletic fee' => 300.0],
            collect($result['lines'])->mapWithKeys(fn ($l) => [$l['description'] => $l['amount']])->all(),
        );
        $this->assertSame([4600.0, 2100.0, 210.0, 4390.0], [$result['gross'], $result['tuition_total'], $result['discount'], $result['net']]);
        $this->assertSame([1756.0, 1317.0, 1317.0], array_column($result['installments'], 'amount'));

        $saved = app(AssessmentService::class)->assess($this->enrollment, $this->scheme);
        $this->assertSame('4390.00', $saved->net);
        $this->assertCount(4, $saved->lines);
        $this->assertCount(3, $saved->installments);

        // Re-assessing replaces the lines instead of adding to them.
        app(AssessmentService::class)->assess($this->enrollment, null);
        $this->assertSame(1, Assessment::query()->count());
        $this->assertSame('4600.00', Assessment::query()->sole()->net);
        $this->assertSame(4, Assessment::query()->sole()->lines()->count());
    }

    public function test_assessment_needs_fees(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->setUpFees();
        Fee::query()->delete();

        $this->expectException(ValidationException::class);
        app(AssessmentService::class)->assess($this->enrollment, null);
    }

    public function test_payments_adjustments_and_cancelled_ors_make_the_balance(): void
    {
        $this->actingAs($cashier = $this->userWithRole('cashier'));
        $this->setUpFees();
        app(AssessmentService::class)->assess($this->enrollment, $this->scheme);
        $student = $this->enrollment->student;
        $payments = app(PaymentService::class);
        $ledger = app(LedgerService::class);

        $this->assertSame('0000001', $payments->nextOrNo());
        $or = $payments->record($student, $this->cashData('0000001'), 1000, null, [['description' => 'Transcript of records', 'amount' => 150]]);
        $this->assertSame('1150.00', $or->total);
        $this->assertSame($cashier->id, $or->received_by);
        $this->assertSame(3390.0, $ledger->balance($this->enrollment)); // the transcript fee is not on account
        $this->assertSame('0000002', $payments->nextOrNo());

        FeeAdjustment::query()->create(['enrollment_id' => $this->enrollment->id, 'type' => AdjustmentType::Discount, 'description' => 'Sibling discount', 'amount' => 390, 'adjusted_on' => today()]);
        $this->assertSame(3000.0, $ledger->balance($this->enrollment));

        // Refused: used OR no., check without its number, card without reference, more than the balance.
        $this->assertRefused(fn () => $payments->record($student, $this->cashData('0000001'), 10, null), 'or_no');
        $this->assertRefused(fn () => $payments->record($student, $this->cashData('0000002', ['method' => 'check']), 10, null), 'check_no');
        $this->assertRefused(fn () => $payments->record($student, $this->cashData('0000002', ['method' => 'card']), 10, null), 'reference_no');
        $this->assertRefused(fn () => $payments->record($student, $this->cashData('0000002'), 3000.01, null), 'on_account');
        $this->assertRefused(fn () => $payments->record($student, $this->cashData('0000002'), 0, null), 'on_account');

        $check = $payments->record($student, $this->cashData('0000002', ['method' => 'check', 'check_no' => '12345', 'bank' => 'BDO']), 3000, $this->firstSem->id);
        $this->assertSame(0.0, $ledger->balance($this->enrollment));

        // Cancelling the check OR puts the balance back; the ledger shows it struck out.
        $this->actingAs($this->userWithRole('accountant'));
        $payments->cancel($check, 'Check bounced');
        $this->assertSame(3000.0, $ledger->balance($this->enrollment));
        $this->assertTrue(collect($ledger->entries($this->enrollment))->firstWhere('particulars', '0000002 Tuition - Check (cancelled)')['cancelled']);
        $this->assertRefused(fn () => $payments->cancel($check->fresh(), 'again'), 'reason');

        $day = $payments->collection(today()->toDateString(), today()->toDateString());
        $this->assertSame(1150.0, $day['total']);
        $this->assertSame(1150.0, $day['by_method']['Cash']);
        $this->assertCount(1, $day['cancelled']);
    }

    public function test_copy_fees_to_another_school_year(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->setUpFees();
        $next = SchoolYear::query()->create(['name' => '2027-2028', 'starts_on' => '2027-06-14', 'ends_on' => '2028-04-30']);

        $copied = app(FeeMaintenanceService::class)->copy($this->year, $next, 10);
        $this->assertSame(['fees' => 8, 'excluded' => 1, 'schemes' => 1], $copied);
        $this->assertSame('660.00', Fee::query()->where('school_year_id', $next->id)->whereNotNull('program_id')->value('amount'));
        $this->assertSame('2027-06-14', PaymentScheme::query()->where('school_year_id', $next->id)->sole()->installments[0]['due_on']);

        // Running it again copies nothing.
        $this->assertSame(['fees' => 0, 'excluded' => 0, 'schemes' => 0], app(FeeMaintenanceService::class)->copy($this->year, $next));
    }

    public function test_assessment_and_payment_pages(): void
    {
        $this->setUpFees();
        $this->actingAs($this->userWithRole('accountant'));

        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])->test(AssessmentPage::class)
            ->assertSee('Not assessed yet')
            ->assertSee('Computer laboratory fee (ITCC 001)')
            ->fillForm(['payment_scheme_id' => $this->scheme->id])
            ->assertSee('4,390.00')
            ->call('assess')
            ->assertHasNoFormErrors()
            ->assertNotified('Assessment saved')
            // Saving opens the student's Payment (user request 2026-12-18).
            ->assertRedirect(PaymentPage::getUrl(['student' => $this->enrollment->student_id, 'term' => $this->enrollment->term_id]));
        $this->assertSame('4390.00', Assessment::query()->sole()->net);

        // Staff who can't take payments stay on the Assessment page.
        $this->actingAs($this->userWithRole('registrar'));
        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])->test(AssessmentPage::class)
            ->call('assess')->assertHasNoFormErrors()->assertNotified('Assessment saved')->assertNoRedirect();
        $this->actingAs($this->userWithRole('accountant'));

        Livewire::withQueryParams(['student' => $this->enrollment->student_id])->test(PaymentPage::class)
            ->assertSee('Total balance')
            ->assertSee('4,390.00')
            ->assertFormSet(['or_no' => '0000001'])
            ->fillForm(['on_account' => 1756, 'method' => 'cash'])
            ->call('pay')
            ->assertHasNoFormErrors()
            ->assertNotified('OR 0000001 saved')
            ->assertFormSet(['or_no' => '0000002', 'on_account' => null])
            ->assertSee('Print OR 0000001');
        $this->assertSame(2634.0, app(LedgerService::class)->balance($this->enrollment));

        Livewire::withQueryParams(['student' => $this->enrollment->student_id])->test(PaymentPage::class)
            ->fillForm(['on_account' => 99999, 'method' => 'cash'])
            ->call('pay')
            ->assertHasFormErrors(['on_account']);

        Livewire::withQueryParams(['student' => $this->enrollment->student_id])->test(StudentLedger::class)
            ->assertSee('Tuition Fee')
            ->assertSee('0000001 Tuition - Cash')
            ->assertSee('2,634.00');

        Livewire::test(DailyCashCollection::class)->assertSee('0000001')->assertSee('1,756.00');

        $payment = Payment::query()->sole();
        foreach ([
            route('fees-documents.assessment', $this->enrollment),
            route('fees-documents.receipt', $payment),
            route('fees-documents.statement', $this->enrollment->student_id),
            route('fees-documents.collection', ['from' => today()->toDateString()]),
        ] as $url) {
            $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_fee_maintenance_create_from_a_tab(): void
    {
        $this->actingAs($this->userWithRole('accountant'));

        Livewire::test(ManageCollegeFees::class)
            ->set('activeTab', 'miscellaneous')
            ->callAction('create', data: ['school_year_id' => $this->year->id, 'category' => 'miscellaneous', 'name' => 'Library fee', 'basis' => 'fixed', 'amount' => 750, 'is_active' => true])
            ->assertHasNoActionErrors()
            ->assertCanSeeTableRecords(Fee::query()->get());

        $this->assertSame(['miscellaneous', '750.00'], [Fee::query()->sole()->category->value, Fee::query()->sole()->amount]);
    }

    public function test_cashier_cannot_assess_or_change_fees(): void
    {
        $this->setUpFees();
        $this->actingAs($this->userWithRole('cashier'));

        $this->assertTrue(PaymentPage::canAccess());
        $this->assertTrue(AssessmentPage::canAccess());
        $this->assertFalse(AssessmentPage::canAssess());
        $this->get(ManageCollegeFees::getUrl())->assertForbidden();

        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])->test(AssessmentPage::class)
            ->call('assess')
            ->assertForbidden();
    }

    public function test_every_fees_page_opens_for_the_accountant(): void
    {
        $this->setUpFees();
        app(AssessmentService::class)->assess($this->enrollment, $this->scheme);
        $this->actingAs($this->userWithRole('accountant'));
        app(PaymentService::class)->record($this->enrollment->student, $this->cashData('0000001'), 500, null);
        FeeAdjustment::query()->create(['enrollment_id' => $this->enrollment->id, 'type' => AdjustmentType::Scholarship, 'description' => 'Academic scholar', 'amount' => 100, 'adjusted_on' => today()]);

        foreach ([
            \App\Modules\Accounting\Filament\Resources\Fees\FeeResource::getUrl() => 'Tuition fees',
            \App\Modules\Accounting\Filament\Resources\ExcludedSubjects\ExcludedSubjectResource::getUrl() => 'GECC 001',
            \App\Modules\Accounting\Filament\Resources\PaymentSchemes\PaymentSchemeResource::getUrl() => 'Midterm 30%',
            \App\Modules\Accounting\Filament\Resources\FeeAdjustments\FeeAdjustmentResource::getUrl() => 'Academic scholar',
            \App\Modules\Accounting\Filament\Resources\Payments\PaymentResource::getUrl() => '0000001',
            AssessmentPage::getUrl() => 'Assessment',
            PaymentPage::getUrl() => 'Payment',
            StudentLedger::getUrl() => 'Student ledger',
            DailyCashCollection::getUrl() => '0000001',
        ] as $url => $text) {
            $this->get($url)->assertOk()->assertSee($text);
        }

        // Sidebar: the two fees groups; accountants have no Admission, Enrollment or Registrar pages.
        $this->get(AssessmentPage::getUrl())->assertSeeInOrder(['Fees &amp; Assessment', 'Fee maintenance'], false)
            ->assertDontSee('Courses Offered');
    }

    public function test_teacher_sees_no_fees_pages(): void
    {
        $this->actingAs($this->userWithRole('teacher'));

        $this->assertFalse(PaymentPage::canAccess());
        $this->assertFalse(AssessmentPage::canAccess());
        $this->get(PaymentPage::getUrl())->assertForbidden();
    }

    private function assertRefused(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }
}
