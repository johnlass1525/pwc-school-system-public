<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Database\Seeders\TuitionFees20262027Seeder;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Tuition 2026-2027 from the old system's college and basic ed lists. */
class TuitionFeesTest extends RegistrarTestCase
{
    private function tuition(?Program $program, ?string $level = null, ?string $chargeTo = null): ?Fee
    {
        return Fee::query()->where('category', FeeCategory::Tuition)
            ->where('program_id', $program?->id)
            ->where('grade_level_id', $level ? $this->level($level)->id : null)
            ->where('charge_to', $chargeTo)->first();
    }

    private function charged(Program $program, string $level, TermType $termType, array $student = [], ?Term $term = null, ?Student $existing = null): array
    {
        $curriculum = Curriculum::query()->where('program_id', $program->id)->first()
            ?? $this->curriculum($this->level($level), $termType, [$program->code.' 101'], $program);
        $s = $existing ?? Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $program->id, ...$student]);
        $e = app(EnrollmentService::class)->enroll($s, $term ?? ($this->level($level)->department->enrollsPerSemester() ? $this->firstSem : $this->fullYear), $this->level($level), $program);

        return collect(app(AssessmentService::class)->compute($e)['lines'])->filter(fn ($l) => $l['category'] === FeeCategory::Tuition)
            ->mapWithKeys(fn ($l) => [$l['description'] => $l['amount']])->all();
    }

    public function test_college_and_basic_ed_tuition(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $bsit = $this->program('BSIT', Department::College);
        $evening = $this->program('BSIT - EP', Department::College);
        $bsed = $this->program('BSEd', Department::College);
        $weekend = $this->program('BFA FD - WkC', Department::College);
        $weekend->update(['major' => 'Fashion Design']);
        $stem = $this->program('STEM', Department::SeniorHigh);
        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Tuition, 'name' => 'Tuition', 'basis' => FeeBasis::PerUnit, 'amount' => 550, 'department' => Department::College, 'program_id' => $evening->id]);

        $rates = TuitionFees20262027Seeder::collegeRates();
        $this->assertCount(66, $rates);
        $this->assertSame([1 => 550.0, 2 => 500.0, 3 => 450.0, 4 => 400.0, 5 => 350.0], $rates['BSIT-EP']['years']);
        $this->assertSame(['total', 38310.0], [$rates['DPS-FT']['basis'], $rates['DPS-FT']['all']]);

        $this->seed(TuitionFees20262027Seeder::class);
        $this->seed(TuitionFees20262027Seeder::class); // safe to re-run

        $this->assertSame('791.03', $this->tuition(null)->amount); // College default list
        $this->assertSame('791.03', $this->tuition($bsit)->amount);
        $this->assertSame('791.03', $this->tuition($bsed)->amount); // from BSED:::MATHEMATICS / VALUES EDUCATION
        $this->assertNull($this->tuition($evening)); // the all-years 550 is replaced by rates per year level
        $this->assertSame(['550.00', '500.00', '350.00'], [$this->tuition($evening, 'COL1')->amount, $this->tuition($evening, 'COL2')->amount, $this->tuition($evening, 'COL5')->amount]);
        // Major row 1st-4th year, the 5th year from the course's own row.
        $this->assertSame(['550.00', '400.00', '350.00'], [$this->tuition($weekend, 'COL1')->amount, $this->tuition($weekend, 'COL4')->amount, $this->tuition($weekend, 'COL5')->amount]);
        $this->assertSame(['34628.00', '35534.00'], [$this->tuition(null, 'G1')->amount, $this->tuition(null, 'G7')->amount]);
        // Senior High: each strand's own Grade 11 / 12 tuition, regular and (Public).
        $this->assertNull($this->tuition(null, 'G11'));
        $this->assertSame(['36301.00', '16037.00', '15779.00'], [
            $this->tuition($stem, 'G11', 'private_school')->amount, $this->tuition($stem, 'G11', 'public_school')->amount, $this->tuition($stem, 'G12', 'public_school')->amount,
        ]);
        $this->assertSame(['Pre-Nursery', '35473.00'], [$this->level('PN')->name, $this->tuition(null, 'PN')->amount]);
        $this->assertSame('PN', GradeLevel::query()->orderBy('sort_order')->value('code'));

        // College only: basic ed tuition edited since is left as it is.
        $this->tuition(null, 'G1')->update(['amount' => 30000]);
        $this->tuition($bsit)->update(['amount' => 1]);
        (new TuitionFees20262027Seeder)->loadCollege($this->year);
        $this->assertSame(['30000.00', '791.03'], [$this->tuition(null, 'G1')->amount, $this->tuition($bsit)->amount]);

        // Assessments: per unit for college (3 units), yearly for Senior High, the (Public) rate for public school students.
        $this->assertSame(['Tuition (3 units × 791.03)' => 2373.09], $this->charged($bsit, 'COL1', TermType::FirstSemester));
        $this->assertSame(['Tuition (3 units × 550.00)' => 1650.0], $this->charged($evening, 'COL1', TermType::FirstSemester));
        $this->assertSame(['Tuition' => 36301.0], $this->charged($stem, 'G11', TermType::FirstSemester));
        $this->assertSame(['Tuition' => 16037.0], $this->charged($stem, 'G11', TermType::FirstSemester, ['public_school' => true]));

        // Senior High enrolls once for the full year, so its yearly tuition is charged once.
        $student = Student::query()->where('public_school', false)->whereHas('enrollments', fn ($q) => $q->where('grade_level_id', $this->level('G11')->id))->first();
        $this->assertSame(TermType::FullYear, $student->enrollments()->sole()->term->type);
    }
}
