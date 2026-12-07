<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Filament\Pages\Assessment as AssessmentPage;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageBasicEducationFees;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageCollegeFees;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\FeeMaintenanceService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Fees set up per course / strand, with the fee parameters of the old Other Charges Maintenance page. */
class FeeSetupTest extends RegistrarTestCase
{
    private Program $bsit;

    private Program $bsed;

    private Curriculum $bsitCurriculum;

    private Curriculum $bsedCurriculum;

    private Term $secondSem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secondSem = $this->year->terms()->create(['type' => TermType::SecondSemester, 'enrollment_open' => true]);
        $this->bsit = $this->program('BSIT', Department::College);
        $this->bsed = $this->program('BSED', Department::College);
        $this->bsitCurriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'ITCC 002'], $this->bsit);
        $this->curriculum($this->level('COL1'), TermType::SecondSemester, ['ITCC 003'], $this->bsit);
        $this->bsedCurriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['EDUC 101'], $this->bsed);
    }

    private function fee(array $attrs): Fee
    {
        return Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Miscellaneous, 'basis' => FeeBasis::Fixed, 'department' => Department::College, ...$attrs]);
    }

    private function enroll(Program $program, Curriculum $curriculum, ?Term $term = null, array $student = []): Enrollment
    {
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $program->id, ...$student]);

        return app(EnrollmentService::class)->enroll($student, $term ?? $this->firstSem, $this->level('COL1'), $program);
    }

    /** @return array<string, float> description => amount */
    private function charged(Enrollment $enrollment, ?array $optional = null): array
    {
        return collect(app(AssessmentService::class)->compute($enrollment, null, $optional)['lines'])
            ->mapWithKeys(fn ($l) => [$l['description'] => $l['amount']])->all();
    }

    public function test_a_course_with_its_own_list_does_not_get_the_default_list(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->fee(['name' => 'Library Fee', 'amount' => 405]);
        $this->fee(['name' => 'Registration Fee', 'amount' => 415]);
        $this->fee(['name' => 'Insurance Fee', 'category' => FeeCategory::OtherCharge, 'amount' => 120]);
        // BSIT's own miscellaneous list.
        $this->fee(['name' => 'Library Fee', 'amount' => 695, 'program_id' => $this->bsit->id]);
        $this->fee(['name' => 'Athletics Fee', 'amount' => 325, 'program_id' => $this->bsit->id]);

        $this->assertSame(['Athletics Fee' => 325.0, 'Library Fee' => 695.0, 'Insurance Fee' => 120.0], $this->charged($this->enroll($this->bsit, $this->bsitCurriculum)));
        $this->assertSame(['Library Fee' => 405.0, 'Registration Fee' => 415.0, 'Insurance Fee' => 120.0], $this->charged($this->enroll($this->bsed, $this->bsedCurriculum)));
    }

    public function test_fee_parameters(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $own = ['program_id' => $this->bsit->id, 'category' => FeeCategory::OtherCharge];
        $this->fee([...$own, 'name' => 'Student Supreme Council Fee', 'amount' => 75, 'term_type' => TermType::FirstSemester]);
        $this->fee([...$own, 'name' => 'BSIT membership fee (new)', 'amount' => 200, 'charge_to' => FeeChargeTo::New]);
        $this->fee([...$own, 'name' => 'Campus ministry', 'amount' => 120, 'charge_to' => FeeChargeTo::Old]);
        $this->fee([...$own, 'name' => 'Re-admission fee', 'amount' => 50, 'charge_to' => FeeChargeTo::Returnee]);
        $this->fee([...$own, 'name' => 'Foreign Students Fee', 'amount' => 1100, 'foreign_only' => true]);
        $this->fee([...$own, 'name' => 'I.D Fee', 'amount' => 150, 'yearly' => true]);
        $this->fee([...$own, 'name' => 'Thesis binding', 'amount' => 500, 'is_optional' => true]);
        foreach (['ITCC 001', 'ITCC 002'] as $code) {
            $this->fee([...$own, 'name' => 'Laboratory deposit', 'amount' => 300, 'basis' => FeeBasis::PerSubject, 'charged_once' => true, 'subject_id' => Subject::query()->where('code', $code)->value('id')]);
        }

        // New Filipino student, 1st semester.
        $first = $this->enroll($this->bsit, $this->bsitCurriculum);
        $this->assertSame([
            'BSIT membership fee (new)' => 200.0, 'I.D Fee' => 150.0, 'Student Supreme Council Fee' => 75.0, 'Laboratory deposit' => 300.0,
        ], $this->charged($first));

        // Optional fee only when ticked; saved on the assessment and kept on re-assess.
        $optionalId = Fee::query()->where('name', 'Thesis binding')->value('id');
        $this->assertArrayHasKey('Thesis binding', $this->charged($first, [$optionalId]));
        app(AssessmentService::class)->assess($first, null, null, [$optionalId]);
        $this->assertSame([$optionalId], $first->assessment()->first()->optional_fee_ids);
        $this->assertSame('1225.00', app(AssessmentService::class)->assess($first, null)->net);

        // Same student, 2nd semester: old student now, the I.D fee was already charged this school year.
        $second = app(EnrollmentService::class)->enroll($first->student, $this->secondSem, $this->level('COL1'), $this->bsit);
        $this->assertSame(['Campus ministry' => 120.0], $this->charged($second));

        // Foreign returnee.
        $foreign = $this->enroll($this->bsit, $this->bsitCurriculum, null, ['nationality' => 'Korean', 'entry_status' => EntryStatus::Returnee]);
        $charged = $this->charged($foreign);
        $this->assertArrayHasKey('Foreign Students Fee', $charged);
        $this->assertArrayHasKey('Re-admission fee', $charged);
        $this->assertArrayNotHasKey('BSIT membership fee (new)', $charged);
    }

    public function test_copy_fees_from_another_course(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->fee(['name' => 'Library Fee', 'amount' => 405]);
        $this->fee(['name' => 'Energy Fee', 'amount' => 440]);
        $this->fee(['name' => 'Insurance Fee', 'category' => FeeCategory::OtherCharge, 'amount' => 120]);
        $this->fee(['name' => 'Library Fee', 'amount' => 695, 'program_id' => $this->bsit->id]);

        $copied = app(FeeMaintenanceService::class)->copyCourse($this->year, null, $this->bsit->id, [FeeCategory::Miscellaneous->value]);
        $this->assertSame(1, $copied); // Energy Fee; BSIT's own Library Fee is kept
        $this->assertSame(['Energy Fee' => '440.00', 'Library Fee' => '695.00'], Fee::query()->where('program_id', $this->bsit->id)->orderBy('name')->pluck('amount', 'name')->all());

        // Then BSED from BSIT, 10% more.
        app(FeeMaintenanceService::class)->copyCourse($this->year, $this->bsit->id, $this->bsed->id, [FeeCategory::Miscellaneous->value], 10);
        $this->assertSame(['Energy Fee' => '484.00', 'Library Fee' => '764.50'], Fee::query()->where('program_id', $this->bsed->id)->orderBy('name')->pluck('amount', 'name')->all());
    }

    public function test_fees_page_per_course_and_printed_list(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->fee(['name' => 'Library Fee', 'amount' => 405]);
        $this->fee(['name' => 'Athletics Fee', 'amount' => 325, 'program_id' => $this->bsit->id]);

        // The course filter's values are the program ids (not renumbered 0, 1, 2...).
        $stem = $this->program('STEM', Department::SeniorHigh);
        $options = FeeResource::courseOptions();
        $this->assertSame("STEM - {$stem->name}", $options[$stem->id]);
        $this->assertSame("BSIT - {$this->bsit->name}", $options[$this->bsit->id]);
        Livewire::test(ManageBasicEducationFees::class)
            ->set('activeTab', FeeCategory::Miscellaneous->value)
            ->filterTable('program_id', (string) $stem->id)
            ->assertCanNotSeeTableRecords(Fee::query()->where('program_id', $this->bsit->id)->get());

        Livewire::test(ManageCollegeFees::class)
            ->set('activeTab', FeeCategory::Miscellaneous->value)
            ->assertCanSeeTableRecords(Fee::query()->whereNull('program_id')->get())
            ->filterTable('program_id', (string) $this->bsit->id)
            ->assertCanSeeTableRecords(Fee::query()->where('program_id', $this->bsit->id)->get())
            ->assertCanNotSeeTableRecords(Fee::query()->whereNull('program_id')->get())
            ->callAction('create', data: ['name' => 'Energy Fee', 'amount' => 695, 'yearly' => true])
            ->assertHasNoActionErrors()
            ->callAction('copyCourse', data: ['from_program_id' => FeeResource::DEFAULT_LIST, 'to_program_id' => $this->bsed->id, 'categories' => [FeeCategory::Miscellaneous->value]])
            ->assertHasNoActionErrors();

        $energy = Fee::query()->where('name', 'Energy Fee')->sole();
        $this->assertSame([$this->bsit->id, Department::College, FeeCategory::Miscellaneous, true], [$energy->program_id, $energy->department, $energy->category, $energy->yearly]);
        $this->assertTrue(Fee::query()->where('program_id', $this->bsed->id)->where('name', 'Library Fee')->exists());

        $this->get(route('fees-documents.fee-list', ['school_year' => $this->year->id, 'course' => $this->bsit->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('fees-documents.fee-list', ['school_year' => $this->year->id, 'course' => FeeResource::DEFAULT_LIST, 'category' => 'miscellaneous']))
            ->assertOk();
    }

    public function test_bsit_regular_fee_lists_load_without_touching_the_evening_program(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $evening = $this->program('BSIT - EP', Department::College);
        $this->seed(\Database\Seeders\FeeTable20262027Seeder::class);
        $eveningBefore = Fee::query()->where('program_id', $evening->id)->pluck('amount', 'name')->all();

        $this->seed(\Database\Seeders\BsitFees20262027Seeder::class);
        $this->seed(\Database\Seeders\BsitFees20262027Seeder::class); // safe to re-run

        $misc = Fee::query()->where('program_id', $this->bsit->id)->where('category', FeeCategory::Miscellaneous);
        $this->assertSame([15, 5877.0], [$misc->count(), (float) $misc->sum('amount')]);
        $this->assertSame($eveningBefore, Fee::query()->where('program_id', $evening->id)->pluck('amount', 'name')->all());
        $this->assertSoftDeleted('fees', ['program_id' => $this->bsit->id, 'name' => 'BSIT membership fee']); // not on the regular list
        $this->assertSame(FeeChargeTo::New, Fee::query()->where('program_id', $this->bsit->id)->where('name', 'I.D Fee')->sole()->charge_to);
        $intro = Fee::query()->where('program_id', $this->bsit->id)->where('name', 'Introduction to computing')->sole();
        $this->assertSame([null, 'Introduction to Computing'], [$intro->subject_id, $intro->subject_category]);
        $this->assertSame(46, Fee::query()->where('program_id', $this->bsit->id)->where('basis', FeeBasis::PerSubject)->count());
    }

    public function test_hands_on_fees_by_subject_category(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        Subject::query()->whereIn('code', ['ITCC 001', 'ITCC 002'])->update(['category' => 'Capstone Project']);
        Subject::query()->where('code', 'ITCC 003')->update(['category' => 'Lecture']);
        $own = ['program_id' => $this->bsit->id, 'category' => FeeCategory::OtherCharge, 'basis' => FeeBasis::PerSubject];
        $this->fee([...$own, 'name' => 'Final Defense Fee', 'amount' => 2500, 'subject_category' => ' capstone  project ']);
        $this->fee([...$own, 'name' => 'Laboratory deposit', 'amount' => 300, 'subject_category' => 'Capstone Project', 'charged_once' => true]);
        $this->fee([...$own, 'name' => 'Accounting Principles', 'amount' => 314, 'subject_category' => 'Accounting Principles']);
        $this->fee([...$own, 'name' => 'Computing lab', 'amount' => 100, 'subject_id' => Subject::query()->where('code', 'ITCC 002')->value('id')]);

        // ITCC 001 and ITCC 002 carried, both "Capstone Project": charged for each; the deposit once; nothing for a category not carried.
        $this->assertSame([
            'Computing lab (ITCC 002)' => 100.0, 'Final Defense Fee (ITCC 001, ITCC 002)' => 5000.0, 'Laboratory deposit' => 300.0,
        ], $this->charged($this->enroll($this->bsit, $this->bsitCurriculum)));

        Livewire::test(ManageCollegeFees::class)
            ->set('activeTab', FeeCategory::OtherCharge->value)
            ->filterTable('program_id', (string) $this->bsit->id)
            ->assertSee('capstone')
            ->callAction('create', data: ['name' => 'Practicum', 'basis' => FeeBasis::PerSubject->value, 'amount' => 850, 'subject_category' => 'Practicum'])
            ->assertHasNoActionErrors()
            ->callAction('create', data: ['name' => 'No category', 'basis' => FeeBasis::PerSubject->value, 'amount' => 1])
            ->assertHasActionErrors(['subject_category' => 'required']);
    }

    public function test_assessment_page_offers_optional_fees(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->fee(['name' => 'Library Fee', 'amount' => 405]);
        $optional = $this->fee(['name' => 'Thesis binding', 'amount' => 500, 'is_optional' => true]);
        $enrollment = $this->enroll($this->bsed, $this->bsedCurriculum);

        Livewire::withQueryParams(['enrollment' => $enrollment->id])->test(AssessmentPage::class)
            ->assertSee('Optional fees')
            ->fillForm(['optional_fee_ids' => [(string) $optional->id]])
            ->call('assess')
            ->assertHasNoFormErrors();

        $this->assertSame('905.00', $enrollment->assessment()->first()->net);
    }
}
