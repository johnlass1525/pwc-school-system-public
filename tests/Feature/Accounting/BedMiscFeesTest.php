<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Database\Seeders\BedMiscFees20262027Seeder;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Basic ed miscellaneous fees 2026-2027 (old system's list, Pre-Nursery to Grade 10 and Grade 11 Academics / Tech Pro). */
class BedMiscFeesTest extends RegistrarTestCase
{
    /** Expected misc total of a list section: regular-term fees, foreign students' fee left out. */
    private function listTotal(string $section): float
    {
        return round(collect(BedMiscFees20262027Seeder::rows())
            ->where('section', $section)->where('sem', '!=', 'SUM')->where('foreign_only', '0')
            ->sum(fn ($r) => (float) $r['amount']), 2);
    }

    private function miscCharged(string $level, TermType $termType, $term, array $student = [], ?\App\Modules\Registrar\Models\Program $program = null): float
    {
        $curriculum = $this->curriculum($this->level($level), $termType, ["{$level}-SUBJ"], $program);
        $s = Student::factory()->create(['curriculum_id' => $curriculum?->id, 'program_id' => $program?->id, ...$student]);
        $e = app(EnrollmentService::class)->enroll($s, $term, $this->level($level), $program);

        return round(collect(app(AssessmentService::class)->compute($e)['lines'])
            ->filter(fn ($l) => $l['category'] === FeeCategory::Miscellaneous)->sum('amount'), 2);
    }

    public function test_bed_misc_fees_load_per_grade_level(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $this->seed(BedMiscFees20262027Seeder::class);
        $this->seed(BedMiscFees20262027Seeder::class); // safe to re-run

        // 430 Pre-Nursery to Grade 10 fees, and the Grade 11 lists (31 + 30) for each strand, Academics and Tech Pro.
        $this->assertSame(430 + 2 * 61, Fee::query()->where('category', FeeCategory::Miscellaneous)->count());
        $techPro = \App\Modules\Registrar\Models\Program::query()->where('code', 'TECH PRO')->sole();
        $this->assertSame(61, Fee::query()->where('program_id', $techPro->id)->where('grade_level_id', $this->level('G11')->id)->count());
        $this->assertSame(0, Fee::query()->whereNull('program_id')->where('grade_level_id', $this->level('G11')->id)->count());
        $this->assertSame(16916.25, round((float) Fee::query()->where('grade_level_id', $this->level('G1')->id)->sum('amount'), 2));
        $this->assertTrue(Fee::query()->where('grade_level_id', $this->level('PN')->id)->where('name', 'Campus ministry')->sole()->term_type === TermType::Summer);
        $this->assertTrue(Fee::query()->where('grade_level_id', $this->level('G7')->id)->where('name', 'Foreign Students Fee')->sole()->foreign_only);

        // Grade 7 (full year): the Grade 7 list, without the foreign students' fee.
        $this->assertSame($this->listTotal('Grade 7'), $this->miscCharged('G7', TermType::FullYear, $this->fullYear));

        // Grade 11: the regular list, or the (Public) list for a public school student.
        $this->assertSame(10781.0 - 1000.0, $this->miscCharged('G11', TermType::FirstSemester, $this->firstSem, [], $techPro));
        $this->assertSame(5710.0, $this->miscCharged('G11', TermType::FirstSemester, $this->firstSem, ['public_school' => true], $techPro));
    }
}
