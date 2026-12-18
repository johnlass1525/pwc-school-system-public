<?php

namespace Tests\Feature\Accounting;

use App\Models\User;
use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\Pages\Payment as PaymentPage;
use App\Modules\Accounting\Filament\Pages\StudentLedger;
use App\Modules\Accounting\Filament\Resources\PromissoryNotes\Pages\ManagePromissoryNotes;
use App\Modules\Accounting\Filament\Resources\PromissoryNotes\PromissoryNoteResource;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Models\PromissoryNote;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Filament\Pages\Admission\TemporaryStudents;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentNumberService;
use App\Modules\Students\Services\StudentService;
use Database\Seeders\FeeTable20262027Seeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/**
 * Enrollment flow (student -> downpayment or promissory note -> enrollment -> assessment), checked
 * against the old system's Certification of Registration of a 1st-year BSIT evening student.
 */
class EnrollmentFlowTest extends RegistrarTestCase
{
    private Program $bsit;

    private Curriculum $curriculum;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fees.require_downpayment' => true]);

        $this->bsit = $this->program('BSIT', Department::College);
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['GECC 001', 'GECC 002', 'GEPE 001', 'ITCC 001', 'NSTP 001', 'PWC 001'], $this->bsit);
        Subject::query()->update(['units' => 3]);
        Subject::query()->where('code', 'GEPE 001')->update(['units' => 2]); // 17 units in all
        $this->seed(FeeTable20262027Seeder::class);
    }

    private function student(): Student
    {
        return Student::factory()->create(['curriculum_id' => $this->curriculum->id, 'program_id' => $this->bsit->id]);
    }

    private function enroll(Student $student): Enrollment
    {
        return app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $this->bsit);
    }

    private function pay(Student $student, string $orNo, float $amount, ?int $termId = null, array $items = []): void
    {
        app(PaymentService::class)->record($student, ['or_no' => $orNo, 'paid_on' => today()->toDateString(), 'method' => PaymentMethod::Cash->value], $amount, $termId, $items);
    }

    public function test_enrollment_needs_the_downpayment_or_a_promissory_note(): void
    {
        $this->actingAs($this->userWithRole('cashier'));
        $student = $this->student();

        try {
            $this->enroll($student);
            $this->fail('Enrolled without a downpayment.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('No downpayment or promissory note', $e->errors()['student_id'][0]);
        }

        // Less than the scheme's 2,500 downpayment is not enough.
        $this->pay($student, '0068058', 1000, $this->firstSem->id);
        $this->assertSame(1000.0, app(LedgerService::class)->pendingDownpayments($student)->sole()['amount']);
        $this->expectEnrollRefused($student, 'at least 2,500.00');

        $this->pay($student, '0068059', 1500, $this->firstSem->id);
        $enrollment = $this->enroll($student);

        // The downpayments now count on the new enrollment's account.
        $this->assertSame(2, PaymentLine::query()->where('enrollment_id', $enrollment->id)->where('kind', LineKind::Downpayment)->count());
        $this->assertTrue(app(LedgerService::class)->pendingDownpayments($student)->isEmpty());

        // A promissory note clears another student without a downpayment.
        $other = $this->student();
        PromissoryNote::query()->create(['pn_no' => 'PN-1', 'student_id' => $other->id, 'term_id' => $this->firstSem->id, 'amount' => 2500, 'promised_on' => today()->addWeek(), 'reason' => 'Payday', 'approved_by' => 'Finance']);
        $this->assertNotNull($this->enroll($other)->id);
    }

    public function test_registration_gives_a_temporary_id_and_enrollment_the_official_number(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $students = app(StudentService::class);
        $data = ['curriculum_id' => $this->curriculum->id, 'last_name' => 'Santos', 'first_name' => 'Ana', 'birthdate' => '2008-01-02', 'sex' => 'female'];

        // Registration: a temporary ID, the school year (26) then 6 random digits, not official yet.
        $first = $students->register($data);
        $second = $students->register([...$data, 'first_name' => 'Ben']);
        $this->assertTrue($first->is_temporary);
        $this->assertMatchesRegularExpression('/^26\d{6}$/', $first->student_no);
        $this->assertNotSame($first->student_no, $second->student_no);

        // A taken number is never issued again.
        try {
            (new StudentNumberService)->useRandom(fn () => substr($first->student_no, 2))->nextTemporary();
            $this->fail('Issued a taken temporary ID.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Could not find a free temporary ID', $e->getMessage());
        }

        // Downpayment on the temporary ID, then enrollment issues the official YY-NNNN-NNN number.
        $this->pay($first, '0070001', 2500, $this->firstSem->id);
        $temporary = $first->student_no;
        $this->enroll($first);
        $first->refresh();
        $this->assertFalse($first->is_temporary);
        $this->assertMatchesRegularExpression('/^26-\d{4}-\d{3}$/', $first->student_no);
        $this->assertSame($temporary, $first->temporary_no);
        $this->assertNotContains($first->id, Student::query()->where('is_temporary', true)->pluck('id'));

        // The other did not pursue: deleted from Temporary Students (archived), and the ID is never issued again.
        $this->actingAs(tap(User::factory()->create())->assignRole('super_admin'));
        Livewire::test(TemporaryStudents::class)
            ->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first])
            ->callTableAction('deleteTemporary', $second)->assertNotified();
        $this->assertSoftDeleted($second);
        $this->assertNotSame($second->student_no, $students->register([...$data, 'first_name' => 'Cris'])->student_no);

        // Enrolled students, or temporary ones with a valid official receipt, can't be deleted this way.
        $paid = $students->register([...$data, 'first_name' => 'Dina']);
        $this->pay($paid, '0070002', 2500, $this->firstSem->id);
        foreach ([$first, $paid] as $student) {
            try {
                $students->deleteTemporary($student->fresh());
                $this->fail("Deleted {$student->first_name}.");
            } catch (ValidationException) {
                $this->assertNotSoftDeleted($student);
            }
        }
    }

    public function test_assessment_matches_the_old_certification_of_registration(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $student = $this->student();
        $this->pay($student, '68059', 2500, $this->firstSem->id);
        $enrollment = $this->enroll($student);
        $scheme = PaymentScheme::query()->where('name', 'Installment')->sole();

        $assessment = app(AssessmentService::class)->assess($enrollment, $scheme);
        $this->assertSame('17.0', $assessment->tuition_units);
        $this->assertSame('9350.00', $assessment->tuition_total);
        $this->assertSame(3390.0, (float) $assessment->lines->where('category.value', 'miscellaneous')->sum('amount'));
        $this->assertSame(7057.0, (float) $assessment->lines->where('category.value', 'other_charge')->sum('amount'));
        $this->assertSame('19797.00', $assessment->gross);
        $this->assertSame(17297.0, app(LedgerService::class)->balance($enrollment));

        // Personnel tuition privilege: 100% of tuition.
        FeeAdjustment::query()->create(['enrollment_id' => $enrollment->id, 'type' => AdjustmentType::Scholarship, 'description' => 'Personnel TF Privilege', 'percent' => 100, 'amount' => 9350, 'adjusted_on' => today()]);
        $balance = app(LedgerService::class)->balance($enrollment);
        $this->assertSame(7947.0, $balance);
        $this->assertSame([2649.0, 2649.0, 2649.0], array_column(app(AssessmentService::class)->remainingSchedule($scheme, $balance), 'amount'));

        // A non-tuition sale is charged and paid on the same OR; the balance stays.
        $this->pay($student, '73509', 0, null, [['description' => 'Sales (Non-Food)', 'amount' => 286]]);
        $rows = app(LedgerService::class)->entries($enrollment);
        $this->assertSame(['Tuition Fee', 'Miscellaneous Fee', 'Other Charges'], array_slice(array_column($rows, 'particulars'), 0, 3));
        $this->assertContains('68059 Enrollment/downpayment - Cash', array_column($rows, 'particulars'));
        $this->assertContains('73509 - Cash', array_column($rows, 'particulars'));
        $this->assertSame(7947.0, end($rows)['balance']);

        $pdf = $this->get(route('fees-documents.assessment', $enrollment));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

        Livewire::withQueryParams(['student' => $student->id])->test(StudentLedger::class)
            ->assertSee('OLD ACCOUNTS')
            ->assertSee('68059 Enrollment/downpayment - Cash')
            ->assertSee('7,947.00')
            ->fillForm(['show' => 'non_tuition'])
            ->assertSee('73509 - Cash')
            ->assertDontSee('68059 Enrollment/downpayment - Cash');
    }

    public function test_cashier_takes_the_downpayment_on_the_payment_page(): void
    {
        $this->actingAs($this->userWithRole('cashier'));
        $student = $this->student();

        Livewire::withQueryParams(['student' => $student->id])->test(PaymentPage::class)
            ->assertFormSet(['term_id' => $this->firstSem->id]) // nothing owed: the open term's downpayment
            ->assertSee('downpayment before enrollment')
            ->fillForm(['on_account' => 2500])
            ->call('pay')
            ->assertHasNoFormErrors()
            ->assertSee('Downpayment paid for 2026-2027 1st Semester');

        $this->assertNotNull($this->enroll($student)->id);
    }

    public function test_promissory_note_page(): void
    {
        $this->actingAs($this->userWithRole('cashier'));
        $student = $this->student();

        Livewire::test(ManagePromissoryNotes::class)
            ->callAction('create', data: ['student_id' => $student->id, 'term_id' => $this->firstSem->id, 'amount' => 2500, 'promised_on' => today()->addDays(10)->toDateString(), 'reason' => 'Waiting for payday', 'approved_by' => 'VP Finance'])
            ->assertHasNoActionErrors();

        $note = PromissoryNote::query()->sole();
        $this->assertSame('PN-'.now()->format('Y').'-0001', $note->pn_no);
        $this->assertNotNull($this->enroll($student)->id);

        $this->get(PromissoryNoteResource::getUrl())->assertOk()->assertSee($note->pn_no);
    }

    public function test_block_enrollment_needs_a_section_and_its_schedule_prints(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        config(['fees.require_downpayment' => false, 'curriculum.block_requires_section' => true]);
        $student = $this->student();

        try {
            $this->enroll($student);
            $this->fail('Block enrollment without a section was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('section_id', $e->errors());
        }

        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $this->bsit);
        $room = Room::query()->create(['building' => 'Main', 'code' => 'MG 401', 'name' => 'MG 401', 'type' => 'classroom', 'capacity_regular' => 40]);
        ClassSchedule::query()->create([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id'),
            'curriculum_id' => $this->curriculum->id, 'component' => 'lec', 'days' => ['M', 'W'], 'time_from' => '13:00', 'time_to' => '16:00', 'room_id' => $room->id,
        ]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $this->bsit, $section);

        $rows = app(AssessmentService::class)->subjectRows($enrollment)->keyBy(fn ($r) => $r['line']->subject->code);
        $this->assertSame(['MW 1:00PM-4:00PM', 'BSIT 1-A/MG 401'], [$rows['ITCC 001']['schedule'], $rows['ITCC 001']['section']]);
        $this->assertSame(['TBA', 'BSIT 1-A/TBA'], [$rows['GECC 001']['schedule'], $rows['GECC 001']['section']]); // not scheduled yet

        // Without a section the printout says so instead of TBA.
        $enrollment->update(['section_id' => null]);
        $this->assertSame(['No section', '-'], [
            app(AssessmentService::class)->subjectRows($enrollment->fresh())->first()['schedule'],
            app(AssessmentService::class)->subjectRows($enrollment->fresh())->first()['section'],
        ]);
    }

    public function test_irregular_subjects_print_the_schedule_and_section_they_are_taken_in(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        config(['fees.require_downpayment' => false]);
        $student = $this->student();
        $room = Room::query()->create(['building' => 'Main', 'code' => 'MG 402', 'name' => 'MG 402', 'type' => 'classroom', 'capacity_regular' => 40]);
        $a = tap($this->section($this->level('COL1'), 'IRR-A', $this->bsit), fn ($s) => $s->update(['is_block' => false]));
        $b = tap($this->section($this->level('COL1'), 'IRR-B', $this->bsit), fn ($s) => $s->update(['is_block' => false]));
        $meet = fn ($section, string $code, array $days) => ClassSchedule::query()->create([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $this->curriculum->id, 'component' => 'lec', 'days' => $days, 'time_from' => '08:00', 'time_to' => '10:00', 'room_id' => $room->id,
        ]);
        $meet($b, 'GECC 001', ['M']);   // only IRR-B offers GECC 001, Monday 8-10
        $meet($a, 'ITCC 001', ['M']);   // IRR-A's ITCC 001 clashes with it...
        $meet($b, 'ITCC 001', ['T']);   // ...so ITCC 001 is taken in IRR-B on Tuesday

        $ids = Subject::query()->whereIn('code', ['GECC 001', 'ITCC 001'])->orderBy('code')->pluck('id')->all();
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $this->bsit, null, $this->curriculum, $ids);
        $this->assertNull($enrollment->section_id);

        $rows = app(AssessmentService::class)->subjectRows($enrollment->fresh())->keyBy(fn ($r) => $r['line']->subject->code);
        $this->assertSame(['M 8:00AM-10:00AM', 'IRR-B/MG 402'], [$rows['GECC 001']['schedule'], $rows['GECC 001']['section']]);
        $this->assertSame(['T 8:00AM-10:00AM', 'IRR-B/MG 402'], [$rows['ITCC 001']['schedule'], $rows['ITCC 001']['section']]);

        // Enrollments saved before the fix get their sections from the data migration (assignSections).
        $enrollment->subjects()->update(['section_id' => null]);
        $this->assertSame(2, app(ChangeOfSubjectsService::class)->assignSections($enrollment->fresh()));
        $this->assertSame(['IRR-B', 'IRR-B'], $enrollment->subjects()->with('section')->get()->pluck('section.name')->all());
    }

    private function expectEnrollRefused(Student $student, string $message): void
    {
        try {
            $this->enroll($student);
            $this->fail('Enrollment should be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->errors()['student_id'][0]);
        }
    }
}
