<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\ListSchoolYears;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradingSetup;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\GradingSetupService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Grading setup per school year: periods and weights, passing grade, college percentages converted to 1.00-5.00. */
class GradingSetupTest extends RegistrarTestCase
{
    private function grading(): GradingService
    {
        return app(GradingService::class);
    }

    private function setups(): GradingSetupService
    {
        return app(GradingSetupService::class);
    }

    /** @return array<int, EnrollmentSubject> one college subject per student */
    private function collegeSubjects(int $students = 1): array
    {
        $col = $this->level('COL1');
        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($col, TermType::FirstSemester, ['GE1'], $bsit);

        return collect(range(1, $students))->map(fn () => app(EnrollmentService::class)
            ->enroll(Student::factory()->create(), $this->firstSem, $col, $bsit)->subjects()->sole())->all();
    }

    /** @param  array<string, float>  $grades */
    private function encode(EnrollmentSubject $subject, array $grades): EnrollmentSubject
    {
        foreach ($grades as $period => $grade) {
            $this->grading()->encode($subject->fresh(), $period, $grade);
        }

        return $subject->fresh();
    }

    /** @return array<string, mixed> the college setup form data, with changes */
    private function collegeData(array $weights = [1, 1, 1], array $changes = []): array
    {
        return [
            'periods' => [
                ['key' => 'prelim', 'label' => 'Prelim', 'weight' => $weights[0]],
                ['key' => 'midterm', 'label' => 'Midterm', 'weight' => $weights[1]],
                ['key' => 'final', 'label' => 'Final', 'weight' => $weights[2]],
            ],
            ...$changes,
        ];
    }

    public function test_college_grades_are_entered_as_1_to_5_and_basic_education_as_percentages(): void
    {
        [$good, $poor] = $this->collegeSubjects(2);

        // (1.75 + 2.00 + 2.25) / 3 = 2.00.
        $good = $this->encode($good, ['prelim' => 1.75, 'midterm' => 2.00, 'final' => 2.25]);
        $this->assertSame(['2.00', null, SubjectRemark::Passed], [$good->final_grade, $good->final_percentage, $good->remark]);

        $poor = $this->encode($poor, ['prelim' => 5, 'midterm' => 5, 'final' => 5]);
        $this->assertSame(['5.00', SubjectRemark::Failed], [$poor->final_grade, $poor->remark]);

        // Saving the setup keeps College on 1.00-5.00, whatever the form sends.
        $this->setups()->save($this->year, Department::College, $this->collegeData(changes: ['entry' => GradingSetup::ENTRY_PERCENTAGE]));
        $this->assertSame(GradingSetup::ENTRY_POINTS, $this->setups()->rules(Department::College, $this->year->id)['entry']);
        $this->assertSame(GradingSetup::ENTRY_PERCENTAGE, $this->setups()->rules(Department::SeniorHigh, $this->year->id)['entry']);
        $this->assertStringContainsString('1.00 (highest) to 3.00 (passing)', $this->grading()->scaleHint(Department::College, $this->year->id));
        $this->assertStringContainsString('Percentage: 60 to 100', $this->grading()->scaleHint(Department::SeniorHigh, $this->year->id));

        $this->expectException(ValidationException::class);
        $this->grading()->encode($good->fresh(), 'prelim', 85); // a percentage isn't a College grade
    }

    public function test_printed_grade_equivalents_match_1_to_5_with_percentages(): void
    {
        $this->assertSame([
            ['1.00', '99-100'], ['1.25', '96-98'], ['1.50', '93-95'], ['1.75', '90-92'], ['2.00', '87-89'],
            ['2.25', '84-86'], ['2.50', '81-83'], ['2.75', '78-80'], ['3.00', '75-77'], ['5.00', 'Below 75'],
            ['INC', 'Incomplete'], ['Dropped', 'Dropped'],
        ], $this->grading()->gradeEquivalents(Department::College, $this->year->id));
        $this->assertSame([['75% and above', 'Passed'], ['Below 75%', 'Failed'], ['INC', 'Incomplete'], ['Dropped', 'Dropped']],
            $this->grading()->gradeEquivalents(Department::SeniorHigh, $this->year->id));
    }

    public function test_weights_and_passing_grade_come_from_the_school_years_setup(): void
    {
        $this->setups()->save($this->year, Department::College, $this->collegeData([30, 30, 40]));

        // 2.50 * .3 + 2.50 * .3 + 1.50 * .4 = 2.10 => 2.00 (equal weights would be 2.17 => 2.25).
        [$subject] = $this->collegeSubjects();
        $subject = $this->encode($subject, ['prelim' => 2.50, 'midterm' => 2.50, 'final' => 1.50]);
        $this->assertSame('2.00', $subject->final_grade);

        // Junior High passes at 80 this school year.
        $this->setups()->save($this->year, Department::JuniorHigh, [
            'periods' => collect(['q1' => '1st Quarter', 'q2' => '2nd Quarter', 'q3' => '3rd Quarter', 'q4' => '4th Quarter'])
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'weight' => 1])->values()->all(),
            'passing' => 80, 'lowest' => 60,
        ]);
        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, ['MATH7']);
        $math = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->fullYear, $g7)->subjects()->sole();
        $math = $this->encode($math, ['q1' => 78, 'q2' => 78, 'q3' => 79, 'q4' => 79]);
        $this->assertSame(['79.00', SubjectRemark::Failed], [$math->final_grade, $math->remark]);

        // A later school year without its own setup uses this one; an earlier one uses the defaults.
        $next = SchoolYear::query()->create(['name' => '2027-2028', 'starts_on' => '2027-06-14', 'ends_on' => '2028-04-30']);
        $this->assertSame(['prelim' => 30.0, 'midterm' => 30.0, 'final' => 40.0], $this->setups()->rules(Department::College, $next->id)['weights']);
        $this->assertFalse($this->setups()->hasOwnSetup($next, Department::College));
        $old = SchoolYear::query()->create(['name' => '2025-2026', 'starts_on' => '2025-06-16', 'ends_on' => '2026-04-30']);
        $this->assertSame(75.0, $this->setups()->rules(Department::JuniorHigh, $old->id)['passing']);
    }

    public function test_periods_are_fixed_once_graded_and_changes_recompute_final_grades(): void
    {
        [$subject] = $this->collegeSubjects();
        $subject = $this->encode($subject, ['prelim' => 1.00, 'midterm' => 1.00, 'final' => 2.50]);
        $this->assertSame('1.50', $subject->fresh()->final_grade);

        // A fourth period (Pre-final) can't be added after grades are encoded.
        $data = $this->collegeData();
        $data['periods'][] = ['label' => 'Pre-final', 'weight' => 1];
        try {
            $this->setups()->save($this->year, Department::College, $data);
            $this->fail('The periods should be fixed');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('grades are already encoded', $e->getMessage());
        }

        // Different weights recompute the final grade, audited: (1 + 1 + 2.50 * 2) / 4 = 1.75.
        $this->assertSame(1, $this->setups()->save($this->year, Department::College, $this->collegeData([1, 1, 2])));
        $this->assertSame('1.75', $subject->fresh()->final_grade);
        $this->assertTrue(GradingSetup::query()->where('department', Department::College)->sole()->audits()->exists());
        $this->assertTrue($subject->fresh()->audits()->where('event', 'updated')->exists());
    }

    public function test_the_registrar_sets_grading_on_the_school_year(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(ListSchoolYears::class)
            ->assertTableActionVisible('grading', $this->year)
            ->callTableAction('grading', $this->year, data: [
                'college' => $this->collegeData([1, 1, 2]),
            ])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Grading setup saved');

        $this->assertSame(['prelim' => 1.0, 'midterm' => 1.0, 'final' => 2.0], $this->setups()->rules(Department::College, $this->year->id)['weights']);
        $this->assertSame(Department::cases(), GradingSetup::query()->get()->pluck('department')->sortBy(fn ($d) => array_search($d, Department::cases(), true))->values()->all());
        $this->assertSame(75.0, $this->setups()->rules(Department::Elementary, $this->year->id)['passing']);

        $this->actingAs($this->userWithRole('cashier'));
        $this->assertFalse((bool) auth()->user()->can('registrar.setup'));
    }
}
