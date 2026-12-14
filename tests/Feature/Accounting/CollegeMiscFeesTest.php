<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Database\Seeders\CollegeMiscFees20262027Seeder;
use Tests\Feature\Registrar\RegistrarTestCase;

/** College miscellaneous fees 2026-2027 per course, regular and evening, from the old system's lists. */
class CollegeMiscFeesTest extends RegistrarTestCase
{
    private function course(string $code, string $name, ?string $major = null): Program
    {
        return Program::query()->create(['code' => $code, 'name' => $name, 'major' => $major, 'department' => Department::College]);
    }

    /** @return array{0: int, 1: float} number of active miscellaneous fees and their total */
    private function misc(?Program $program): array
    {
        $fees = Fee::query()->where('category', FeeCategory::Miscellaneous)->where('is_active', true)
            ->where('program_id', $program?->id)->when(! $program, fn ($q) => $q->where('department', Department::College))->get();

        return [$fees->count(), round((float) $fees->sum('amount'), 2)];
    }

    public function test_each_course_gets_its_own_regular_or_evening_list(): void
    {
        $bsit = $this->course('BSIT', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY');
        $evening = $this->course('BSIT - EP', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY (EVENING PROGRAM)');
        $bsbaEvening = $this->course('BSBA - EP FM', 'BACHELOR OF SCIENCE IN BUSINESS ADMINISTRATION (EVENING PROGRAM)', 'FINANCIAL MANAGEMENT');
        $bsed = $this->course('BSEd', 'Bachelor of Secondary Education');
        $dps = $this->course('DPS-FT', 'DIPLOMA PROGRAM IN FASHION TECHNOLOGY OLD');
        $other = $this->course('DP-DAA', 'DIPLOMA IN DIGITAL ANIMATION ARTS');
        $old = Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Miscellaneous, 'name' => 'Old evening list fee',
            'basis' => FeeBasis::Fixed, 'amount' => 3390, 'department' => Department::College]);

        $this->seed(CollegeMiscFees20262027Seeder::class);
        $this->seed(CollegeMiscFees20262027Seeder::class); // safe to re-run

        $this->assertSame([22, 5635.0], $this->misc(null)); // "All courses" College list
        $this->assertSoftDeleted($old);
        $this->assertSame([15, 5877.0], $this->misc($bsit));
        $this->assertSame([15, 3390.0], $this->misc($evening));
        $this->assertSame([15, 3390.0], $this->misc($bsbaEvening)); // by name and major
        $this->assertSame([15, 5877.0], $this->misc($bsed)); // its majors' list
        $this->assertSame([2, 700.0], $this->misc($dps)); // 350 all years + 350 1st year 1st semester only
        $this->assertSame([0, 0.0], $this->misc($other)); // no page: uses the "All courses" list
        $this->assertSame(['500.00', '250.00'], [
            Fee::query()->where('program_id', $bsit->id)->where('name', 'Internet Fee')->value('amount'),
            Fee::query()->where('program_id', $evening->id)->where('name', 'Internet Fee')->value('amount'),
        ]);
        $firstYearOnly = Fee::query()->where('program_id', $dps->id)->where('name', 'Miscellaneous')->sole();
        $this->assertSame([$this->level('COL1')->id, TermType::FirstSemester], [$firstYearOnly->grade_level_id, $firstYearOnly->term_type]);

        // Assessment: an evening student is charged the evening list.
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $evening);
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $evening->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $evening);
        $misc = collect(app(AssessmentService::class)->compute($enrollment)['lines'])->where('category', FeeCategory::Miscellaneous);
        $this->assertSame([15, 3390.0], [$misc->count(), round((float) $misc->sum('amount'), 2)]);
    }
}
