<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\DiscountBasis;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Filament\Resources\EducationalAssistances\Pages\ManageEducationalAssistances;
use App\Modules\Accounting\Filament\Resources\FeeAdjustments\Pages\ManageFeeAdjustments;
use App\Modules\Accounting\Models\EducationalAssistance;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\FeeAdjustmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Fee adjustments as on the old page: the percent (from an educational assistance) gives the amount. */
class FeeAdjustmentPercentTest extends RegistrarTestCase
{
    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('accountant'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit); // 3 units
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);
        $this->enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);
        $fee = fn (array $a) => Fee::query()->create(['school_year_id' => $this->year->id, 'department' => Department::College, 'basis' => FeeBasis::Fixed, ...$a]);
        $fee(['category' => FeeCategory::Tuition, 'name' => 'Tuition', 'basis' => FeeBasis::PerUnit, 'amount' => 1000]);
        $fee(['category' => FeeCategory::Miscellaneous, 'name' => 'Library Fee', 'amount' => 500]);
    }

    private function assess(): void
    {
        app(AssessmentService::class)->assess($this->enrollment, null); // tuition 3,000 + misc 500
    }

    public function test_discount_amount_comes_from_the_percent(): void
    {
        $privilege = EducationalAssistance::query()->create(['name' => 'Personnel TF Privilege', 'sub_assistance' => 'Child of employee', 'type' => AdjustmentType::Scholarship, 'percent' => 100, 'basis' => DiscountBasis::Tuition]);
        $data = fn (array $more) => ['student_id' => $this->enrollment->student_id, 'enrollment_id' => $this->enrollment->id, 'adjusted_on' => today()->toDateString(), ...$more];

        // Not assessed yet: refused.
        Livewire::test(ManageFeeAdjustments::class)->callAction('create', data: $data(['type' => 'discount', 'percent' => 10]))->assertNotified('Not saved');
        $this->assertSame(0, FeeAdjustment::query()->count());

        $this->assess();
        Livewire::test(ManageFeeAdjustments::class)
            ->callAction('create', data: $data(['educational_assistance_id' => $privilege->id]))
            ->assertHasNoActionErrors()
            // A percent of tuition + misc, without an educational assistance.
            ->callAction('create', data: $data(['type' => 'discount', 'percent' => 10, 'basis' => 'tuition_misc', 'description' => 'Sibling discount']))
            ->assertHasNoActionErrors()
            // A charge still takes an amount.
            ->callAction('create', data: $data(['type' => 'charge', 'amount' => 200, 'description' => 'Late enrollment fee']))
            ->assertHasNoActionErrors();

        $rows = FeeAdjustment::query()->orderBy('id')->get();
        $this->assertSame(
            [['scholarship', '3000.00', 'Personnel TF Privilege - Child of employee', 'tuition'], ['discount', '350.00', 'Sibling discount', 'tuition_misc'], ['charge', '200.00', 'Late enrollment fee', null]],
            $rows->map(fn ($r) => [$r->type->value, $r->amount, $r->description, $r->basis?->value])->all(),
        );
        $this->assertSame(500.0 - 350.0 + 200.0, app(LedgerService::class)->balance($this->enrollment)); // 3,500 - 3,000 - 350 + 200

        // The summary as on the old page.
        $summary = app(FeeAdjustmentService::class)->summary($this->enrollment);
        $this->assertSame([true, 3000.0, 500.0, 3500.0, 3350.0, 150.0], array_values($summary));
    }

    public function test_fee_adjustment_types_setup_and_fixed_amounts(): void
    {
        Livewire::test(ManageEducationalAssistances::class)
            ->callAction('create', data: ['name' => 'Academic scholar', 'sub_assistance' => 'Dean\'s lister', 'type' => 'scholarship', 'kind' => 'percent', 'percent' => 50, 'basis' => 'tuition', 'is_active' => true])
            ->assertHasNoActionErrors();
        $this->assertSame('Academic scholar · Dean\'s lister (50.00 % on tuition fee)', EducationalAssistance::query()->sole()->label());

        // "New adjustment type" on Fee adjustments: a fixed amount.
        Livewire::test(ManageFeeAdjustments::class)
            ->callAction('newType', data: ['name' => 'Early Bird Discount', 'type' => 'discount', 'kind' => 'fixed', 'fixed_amount' => 250, 'basis' => 'tuition', 'is_active' => true])
            ->assertHasNoActionErrors();
        $early = EducationalAssistance::query()->where('name', 'Early Bird Discount')->sole();
        $this->assertSame([null, '250.00', 'Php 250.00'], [$early->percent, $early->fixed_amount, $early->discountLabel()]);

        // The old list loads: 30 types, percents and fixed amounts, all semesters ticked.
        $this->seed(\Database\Seeders\FeeAdjustmentTypesSeeder::class);
        $this->seed(\Database\Seeders\FeeAdjustmentTypesSeeder::class);
        $this->assertSame(31, EducationalAssistance::query()->count()); // + Academic scholar
        $this->assertSame(['20000.00', DiscountBasis::Tuition], [EducationalAssistance::query()->where('name', 'Ciudades Scholarship')->value('fixed_amount'), EducationalAssistance::query()->where('name', 'Ciudades Scholarship')->sole()->basis]);
        $this->assertTrue(EducationalAssistance::query()->where('name', 'Academic Scholarship- 100% Misc.')->sole()->all_semesters);

        // Amounts: fixed (at most the fees it is on), misc only, tuition + misc + other charges.
        Fee::query()->create(['school_year_id' => $this->year->id, 'department' => Department::College, 'category' => FeeCategory::OtherCharge, 'name' => 'ID', 'basis' => FeeBasis::Fixed, 'amount' => 150]);
        $this->assess(); // tuition 3,000, misc 500, other 150
        $service = app(FeeAdjustmentService::class);
        $prepare = fn (string $name) => $service->prepare(['enrollment_id' => $this->enrollment->id, 'educational_assistance_id' => EducationalAssistance::query()->where('name', $name)->value('id')])['amount'];
        $this->assertSame([250.0, 3000.0, 500.0, 1825.0], [
            $prepare('Early Bird Discount'), $prepare('Ciudades Scholarship'), $prepare('Academic Scholarship- 100% Misc.'), $prepare('50% Athletes Discount'),
        ]);
    }
}
