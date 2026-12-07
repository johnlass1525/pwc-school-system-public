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
            'entry' => GradingSetup::ENTRY_PERCENTAGE,
            'lowest' => 60,
            // Grades as the form's dropdown keeps them ("1.00").
            'conversion' => collect($this->setups()->defaults(Department::College)['conversion'])
                ->map(fn (array $r) => ['min' => $r['min'], 'grade' => number_format($r['grade'], 2, '.', '')])->all(),
            ...$changes,
        ];
    }

    public function test_college_percentages_are_converted_to_the_point_grade(): void
    {
        [$good, $poor] = $this->collegeSubjects(2);

        // (90 + 85 + 80) / 3 = 85 => 2.00.
        $good = $this->encode($good, ['prelim' => 90, 'midterm' => 85, 'final' => 80]);
        $this->assertSame(['2.00', '85.00', SubjectRemark::Passed], [$good->final_grade, $good->final_percentage, $good->remark]);

        // 74.33 rounds to 74, below 75 => 5.00.
        $poor = $this->encode($poor, ['prelim' => 74, 'midterm' => 74, 'final' => 75]);
        $this->assertSame(['5.00', '74.00', SubjectRemark::Failed], [$poor->final_grade, $poor->final_percentage, $poor->remark]);

        $this->assertStringContainsString('converted to 1.00-5.00 (75% and up passes)', $this->grading()->scaleHint(Department::College, $this->year->id));
        $this->expectException(ValidationException::class);
        $this->grading()->encode($good->fresh(), 'prelim', 1.75); // a point grade is below the lowest percentage
    }

    public function test_weights_and_passing_grade_come_from_the_school_years_setup(): void
    {
        $this->setups()->save($this->year, Department::College, $this->collegeData([30, 30, 40]));

        // 80 * .3 + 80 * .3 + 90 * .4 = 84 => 2.25 (equal weights would be 83.33 => 83 => 2.25 too, so check the %).
        [$subject] = $this->collegeSubjects();
        $subject = $this->encode($subject, ['prelim' => 80, 'midterm' => 80, 'final' => 90]);
        $this->assertSame(['2.25', '84.00'], [$subject->final_grade, $subject->final_percentage]);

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
        $subject = $this->encode($subject, ['prelim' => 85, 'midterm' => 85, 'final' => 85]);
        $this->assertSame('2.00', $subject->final_grade);

        // A fourth period (Pre-final) can't be added after grades are encoded, nor the entry changed.
        $data = $this->collegeData();
        $data['periods'][] = ['label' => 'Pre-final', 'weight' => 1];
        foreach ([$data, $this->collegeData(changes: ['entry' => GradingSetup::ENTRY_POINTS])] as $changed) {
            try {
                $this->setups()->save($this->year, Department::College, $changed);
                $this->fail('The periods / entry should be fixed');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('grades are already encoded', $e->getMessage());
            }
        }

        // A different conversion (85 and up = 1.75) recomputes the final grade, audited.
        $conversion = [['min' => 85, 'grade' => 1.75], ['min' => 75, 'grade' => 3.00]];
        $this->assertSame(1, $this->setups()->save($this->year, Department::College, $this->collegeData(changes: ['conversion' => $conversion])));
        $this->assertSame('1.75', $subject->fresh()->final_grade);
        $this->assertTrue(GradingSetup::query()->where('department', Department::College)->sole()->audits()->exists());
        $this->assertTrue($subject->fresh()->audits()->where('event', 'updated')->exists());

        // The conversion table is checked: a higher percentage can't get a worse grade.
        $this->expectException(ValidationException::class);
        $this->setups()->save($this->year, Department::College, $this->collegeData(changes: ['conversion' => [['min' => 90, 'grade' => 2.00], ['min' => 80, 'grade' => 1.50]]]));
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
