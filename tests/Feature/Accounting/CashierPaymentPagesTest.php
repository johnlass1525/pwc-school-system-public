<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Accounting\Filament\Pages\InstallmentFees;
use App\Modules\Accounting\Filament\Pages\OtherSchoolFees;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\InstallmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\OtherSchoolFeeService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Database\Seeders\OtherSchoolFees20262027Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Payment > Installment Fees and Payment > Other School Fees. */
class CashierPaymentPagesTest extends RegistrarTestCase
{
    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 09:00');
        $this->actingAs($this->userWithRole('cashier'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** BSIT 1st year assessed 6,000: downpayment 1,000, Midterm 2,500 (Aug 1, past), Finals 2,500 (Mar 1, not yet due). */
    private function assessed(?Student $student = null): Enrollment
    {
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $student?->update(['curriculum_id' => $curriculum->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student ?? Student::factory()->create(['curriculum_id' => $curriculum->id]), $this->firstSem, $this->level('COL1'), $bsit);
        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Miscellaneous, 'basis' => FeeBasis::Fixed, 'name' => 'School fees', 'amount' => 6000]);
        $scheme = PaymentScheme::query()->create([
            'school_year_id' => $this->year->id, 'name' => 'Installment', 'downpayment' => 1000,
            'installments' => [['label' => 'Midterm', 'due_on' => '2026-08-01', 'percent' => 50], ['label' => 'Finals', 'due_on' => '2027-03-01', 'percent' => 50]],
        ]);
        app(AssessmentService::class)->assess($enrollment, $scheme);

        return $enrollment->fresh();
    }

    private function receipt(string $orNo): array
    {
        return ['or_no' => $orNo, 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash->value];
    }

    public function test_installment_schedule_applies_payments_in_order(): void
    {
        $enrollment = $this->assessed();
        app(PaymentService::class)->record($enrollment->student, $this->receipt('A-1'), 1500, $this->firstSem->id);

        $open = app(InstallmentService::class)->openAccounts($enrollment->student);
        $this->assertCount(1, $open);
        $this->assertSame(
            [['Downpayment', 1000.0, 0.0, 'Paid'], ['Midterm', 500.0, 2000.0, 'Due'], ['Finals', 0.0, 2500.0, 'Not yet due']],
            collect($open[0]['rows'])->map(fn ($r) => [$r['label'], $r['paid'], $r['remaining'], $r['status']])->all(),
        );
        $this->assertSame(2000.0, $open[0]['due_now']);
        $this->assertSame(4500.0, $open[0]['account']['balance']);
    }

    public function test_installment_page_suggests_the_amount_due_and_pays_the_balance(): void
    {
        $enrollment = $this->assessed();
        app(PaymentService::class)->record($enrollment->student, $this->receipt('A-1'), 1500, $this->firstSem->id);

        $page = Livewire::test(InstallmentFees::class)
            ->fillForm(['student_id' => $enrollment->student_id])
            ->assertSet('data.enrollment_id', $enrollment->id)
            ->assertSet('data.amount', '2000.00')
            ->assertSee('Not yet due');

        // More than the remaining balance is refused on the amount.
        $page->set('data.amount', 5000)->call('pay')->assertHasErrors(['data.amount']);

        $page->set('data.amount', 2000)->call('pay')->assertHasNoErrors()->assertNotified();
        $line = Payment::query()->latest('id')->firstOrFail()->lines()->sole();
        $this->assertSame([LineKind::Account, $enrollment->id, '2000.00'], [$line->kind, $line->enrollment_id, $line->amount]);
        $this->assertSame(2500.0, app(LedgerService::class)->account($enrollment)['balance']);
        $page->assertSet('data.amount', '2500.00'); // next: Finals
    }

    public function test_other_school_fees_list_is_loaded_and_never_assessed(): void
    {
        $this->seed(OtherSchoolFees20262027Seeder::class);
        $this->seed(OtherSchoolFees20262027Seeder::class); // safe to re-run

        $list = app(OtherSchoolFeeService::class)->list($this->year->id);
        $this->assertCount(412, $list);
        $this->assertSame('4000.00', $list->firstWhere('name', 'Yearbook 2025')->amount);
        $this->assertSame('1083.50', $list->firstWhere('name', 'Books-G7 Science for Changing World')->amount);
        $this->assertTrue($list->every(fn (Fee $fee) => $fee->pay_at_cashier && $fee->category === FeeCategory::OtherSchoolFee));

        $enrollment = $this->assessed();
        $this->assertSame(['School fees'], app(AssessmentService::class)->applicableFees($enrollment)->pluck('name')->all());
    }

    public function test_other_school_fees_are_paid_on_one_or(): void
    {
        $student = Student::factory()->create();
        $book = Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::OtherSchoolFee, 'basis' => FeeBasis::Fixed, 'name' => 'Books-G7 Science', 'amount' => 1083.50, 'pay_at_cashier' => true]);
        $open = Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::OtherSchoolFee, 'basis' => FeeBasis::Fixed, 'name' => 'Bus Service', 'amount' => 1, 'pay_at_cashier' => true]);
        $otherYear = SchoolYear::query()->create(['name' => '2027-2028', 'starts_on' => '2027-06-15', 'ends_on' => '2028-04-30']);
        $old = Fee::query()->create(['school_year_id' => $otherYear->id, 'category' => FeeCategory::OtherSchoolFee, 'basis' => FeeBasis::Fixed, 'name' => 'Old', 'amount' => 50, 'pay_at_cashier' => true]);

        $page = Livewire::test(OtherSchoolFees::class)
            ->fillForm(['student_id' => $student->id])
            ->assertSet('data.term_id', $this->firstSem->id)   // no year level on file: the current semester
            ->set('data.items', ['a' => ['fee_id' => null, 'quantity' => 2, 'amount' => null], 'b' => ['fee_id' => null, 'quantity' => 1, 'amount' => null]])
            ->set('data.items.a.fee_id', $book->id)
            ->assertSet('data.items.a.amount', '2167.00')   // list price × 2
            ->set('data.items.b.fee_id', $open->id)
            ->assertSet('data.items.b.amount', null)        // ₱1.00 in the old list: typed in
            ->call('pay')
            ->assertHasErrors(['data.items.b.amount']);

        $page->set('data.items.b.amount', 350)->call('pay')->assertHasNoErrors()->assertNotified();

        $payment = Payment::query()->with('lines')->sole();
        $this->assertSame('2517.00', $payment->total);
        $this->assertSame([['Books-G7 Science x2', '2167.00'], ['Bus Service', '350.00']],
            $payment->lines->map(fn ($l) => [$l->description, $l->amount])->all());
        $this->assertTrue($payment->lines->every(fn ($l) => $l->kind === LineKind::Other && $l->term_id === $this->firstSem->id));

        // A fee of another school year's list can't be paid with this year's list.
        $this->expectException(ValidationException::class);
        app(OtherSchoolFeeService::class)->pay($student, $this->firstSem, $this->receipt('X-9'), [['fee_id' => $old->id, 'quantity' => 1, 'amount' => 50]]);
    }

    public function test_other_fees_paid_show_on_the_ledger_and_the_assessment(): void
    {
        $student = Student::factory()->create(['grade_level_id' => $this->level('COL1')->id]);
        $id = Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::OtherSchoolFee, 'basis' => FeeBasis::Fixed, 'name' => 'School ID', 'amount' => 150, 'pay_at_cashier' => true]);

        // Paid before enrolling, with no semester given: it still belongs to the default semester for the level.
        app(PaymentService::class)->record($student, $this->receipt('B-1'), 0, null, [['description' => 'Publication', 'amount' => 100]]);
        app(OtherSchoolFeeService::class)->pay($student, $this->firstSem, $this->receipt('B-2'), [['fee_id' => $id->id, 'quantity' => 1, 'amount' => 150]]);
        $this->assertSame([$this->firstSem->id], Payment::query()->with('lines')->get()->flatMap->lines->pluck('term_id')->unique()->values()->all());

        $enrollment = $this->assessed($student);
        $ledger = collect(app(LedgerService::class)->entries($enrollment));
        $this->assertSame([100.0, 150.0], $ledger->whereIn('particulars', ['Publication', 'School ID'])->pluck('debit')->sort()->values()->all());
        $this->assertTrue($ledger->contains(fn ($r) => $r['particulars'] === 'B-2 - Cash' && $r['credit'] === 150.0));
        $this->assertSame(4500.0 + 1500.0, app(LedgerService::class)->account($enrollment)['balance']); // not part of the balance

        // Three fees on one OR: three debits, one credit for their total under the OR number.
        app(PaymentService::class)->record($student, $this->receipt('B-3'), 0, $this->firstSem->id, [
            ['description' => 'Transcript', 'amount' => 200], ['description' => 'Certification', 'amount' => 100], ['description' => 'Diploma', 'amount' => 300],
        ]);
        $ledger = collect(app(LedgerService::class)->entries($enrollment));
        $this->assertSame([200.0, 100.0, 300.0], $ledger->whereIn('particulars', ['Transcript', 'Certification', 'Diploma'])->pluck('debit')->values()->all());
        $credits = $ledger->filter(fn ($r) => str_starts_with($r['particulars'], 'B-3'));
        $this->assertSame([['B-3 - Cash', 600.0]], $credits->map(fn ($r) => [$r['particulars'], $r['credit']])->values()->all());
        $this->assertSame(4500.0 + 1500.0, app(LedgerService::class)->account($enrollment)['balance']);

        $this->actingAs($this->userWithRole('accountant'));
        Livewire::withQueryParams(['student' => $student->id])->test(Assessment::class)
            ->assertSee('Other fees paid this term')
            ->assertSee('B-2')
            ->assertSee('School ID')
            ->assertSee('Publication');
    }

    public function test_pages_are_for_cashiers(): void
    {
        $this->get(InstallmentFees::getUrl())->assertOk();
        $this->get(OtherSchoolFees::getUrl())->assertOk();

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(InstallmentFees::getUrl())->assertForbidden();
        $this->get(OtherSchoolFees::getUrl())->assertForbidden();
    }
}
