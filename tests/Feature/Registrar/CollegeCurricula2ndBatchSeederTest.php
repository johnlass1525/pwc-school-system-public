<?php

namespace Tests\Feature\Registrar;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\CurriculumImportService;
use Database\Seeders\CollegeCurricula2ndBatchSeeder;

class CollegeCurricula2ndBatchSeederTest extends RegistrarTestCase
{
    /** Printed per curriculum ("E:\CURRICULUM TED\2nd batch" PDFs): [subjects, total units, Summer subjects]. */
    private const PRINTED = [
        'bspsych-stem-2020-2021.csv' => [52, 165, 2], 'bspsych-stem-ep-2020-2021.csv' => [52, 165, 2],
        'bspsych-humms-2020-2021.csv' => [52, 165, 2], 'bspsych-humms-ep-2020-2021.csv' => [52, 165, 2],
        'bspsych-non-stem-humms-2020-2021.csv' => [54, 171, 4], 'bspsych-non-stem-humms-ep-2020-2021.csv' => [54, 171, 4],
        'bsed-math-2020-2021.csv' => [61, 185, 6], 'bsed-math-ep-2020-2021.csv' => [61, 185, 8],
        'bsed-values-2020-2021.csv' => [61, 182, 6], 'bsed-values-ep-2020-2021.csv' => [61, 182, 8],
        'bstm-2020-2021.csv' => [60, 176, 2], 'bstm-ep-2020-2021.csv' => [60, 176, 2],
    ];

    public function test_the_data_files_match_the_printed_curricula(): void
    {
        $this->assertCount(12, CollegeCurricula2ndBatchSeeder::curricula());
        foreach (CollegeCurricula2ndBatchSeeder::curricula() as [$file]) {
            $rows = collect(CurriculumImportService::readCsv(database_path("data/curricula/{$file}")));
            [$count, $units, $summer] = self::PRINTED[$file];
            $this->assertSame($count, $rows->count(), $file);
            $this->assertEquals($units, $rows->sum(fn (array $row) => (float) $row['lec_units'] + (float) $row['lab_units']), $file);
            $this->assertSame($summer, $rows->where('term', 'summer')->count(), $file);
        }
    }

    public function test_loads_each_course_curriculum_and_its_subject_fees_apply(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        foreach (CollegeCurricula2ndBatchSeeder::curricula() as [, $code, $class]) {
            Program::query()->create(['code' => $code, 'name' => $code, 'department' => Department::College, 'class_schedule' => $class,
                'major' => str_contains($code, 'MATH') ? 'MATHEMATICS' : (str_contains($code, 'VE') ? 'VALUES EDUCATION' : null)]);
        }
        // An existing subject without units (as in the old subject list) gets the printed ones.
        Subject::query()->create(['code' => 'PEPC 002', 'name' => 'Psychological Statistics', 'department' => Department::College,
            'category' => 'Psychological Statistics', 'lec_units' => 0, 'lab_units' => 0]);

        $this->seed(CollegeCurricula2ndBatchSeeder::class);
        $this->seed(CollegeCurricula2ndBatchSeeder::class);
        $this->assertSame(12, Curriculum::query()->where('department', Department::College)->count());

        $stem = Curriculum::query()->whereHas('program', fn ($q) => $q->where('code', 'BS PSYCH (STEM)'))->sole();
        $this->assertSame([ClassSchedule::Regular, '2020-2021', 165.0], [$stem->class_schedule, $stem->effective_school_year, $stem->totalUnits()]);
        $line = fn (Curriculum $c, string $code) => $c->subjects()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
        $this->assertSame(['PEPC 001', 'PEPC 002'], $line($stem, 'PEPC 003')->prerequisites->pluck('code')->sort()->values()->all());
        $this->assertSame(TermType::Summer, $line($stem, 'ESPE 002')->term_type);
        $this->assertSame(5.0, (float) Subject::query()->where('code', 'PEPC 002')->value('units'));
        $this->assertSame(['GEEL 001', 'GEEL 001B', 'GEEL 001C'], $line($stem, 'GEEL 001A')->options->pluck('code')->sort()->values()->all());
        $this->get(CurriculumResource::getUrl('view', ['record' => $stem]))->assertOk()->assertSee('SUMMER');

        $values = Curriculum::query()->whereHas('program', fn ($q) => $q->where('code', 'BSED - EVENING VE'))->sole();
        $this->assertSame([ClassSchedule::Evening, 182.0], [$values->class_schedule, $values->totalUnits()]);

        // The course's subject fee (by subject category) is charged on the assessment of the term that has the subject.
        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::OtherCharge, 'name' => 'Psychological Statistics',
            'basis' => 'per_subject', 'amount' => 1800, 'program_id' => $stem->program_id, 'subject_category' => 'Psychological Statistics']);
        $firstSem = CurriculumSubject::query()->with('subject')->for($this->level('COL1'), TermType::FirstSemester, $stem)->get()->pluck('subject');
        $estimate = app(AssessmentService::class)->estimate($this->firstSem, $stem->program, $this->level('COL1'), $firstSem, false);
        $this->assertSame(1800.0, (float) collect($estimate['lines'])->firstWhere('description', 'Psychological Statistics (PEPC 002)')['amount']);
    }
}
