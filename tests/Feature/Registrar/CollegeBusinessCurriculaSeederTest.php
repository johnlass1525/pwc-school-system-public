<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Services\CurriculumImportService;
use Database\Seeders\CollegeBusinessCurriculaSeeder;

/** BMMA, BPE, BSA, BSBA (Financial Management) and BSEntrep curricula, Regular and Evening, from the old system. */
class CollegeBusinessCurriculaSeederTest extends RegistrarTestCase
{
    /** Total academic units printed on each PDF. */
    private const PRINTED_UNITS = [
        'bmma-2021-2022.csv' => 147, 'bmma-ep-2021-2022.csv' => 147, 'bpe-2020-2021.csv' => 191, 'bpe-ep-2020-2021.csv' => 191,
        'bsa-abm-2020-2021.csv' => 203, 'bsa-abm-ep-2020-2021.csv' => 203, 'bsa-non-abm-2020-2021.csv' => 209, 'bsa-non-abm-ep-2020-2021.csv' => 209,
        'bsba-fm-2020-2021.csv' => 146, 'bsba-fm-ep-2020-2021.csv' => 149, 'bsba-fm-non-abm-2020-2021.csv' => 161, 'bsba-fm-non-abm-ep-2020-2021.csv' => 161,
        'bsentrep-2020-2021.csv' => 156, 'bsentrep-ep-2020-2021.csv' => 153, 'bsentrep-non-abm-2020-2021.csv' => 168, 'bsentrep-non-abm-ep-2020-2021.csv' => 168,
    ];

    public function test_the_data_files_match_the_printed_unit_totals(): void
    {
        foreach (CollegeBusinessCurriculaSeeder::curricula() as [$file]) {
            $units = collect(CurriculumImportService::readCsv(database_path("data/curricula/{$file}")))
                ->sum(fn (array $row) => (float) $row['lec_units'] + (float) $row['lab_units']);
            $this->assertEquals(self::PRINTED_UNITS[$file], $units, $file);

            // Every semester is a normal load (the printed ones go up to 35 units): a missed year heading would merge
            // two years into one semester.
            $heaviest = collect(CurriculumImportService::readCsv(database_path("data/curricula/{$file}")))
                ->groupBy(fn (array $row) => "{$row['year']}|{$row['term']}")
                ->map(fn ($rows) => $rows->sum(fn (array $row) => (float) $row['lec_units'] + (float) $row['lab_units']))
                ->max();
            $this->assertLessThanOrEqual(36, $heaviest, $file);
        }
        $this->assertCount(16, CollegeBusinessCurriculaSeeder::curricula());
    }

    public function test_summer_subjects_are_in_summer_as_printed(): void
    {
        // Summer subjects per printed curriculum ("CURRICULUM TED" PDFs, 2026-12-18); BSBA and BS Entrep (ABM) have none.
        $printed = [
            'bmma-2021-2022.csv' => 2, 'bmma-ep-2021-2022.csv' => 3, 'bpe-2020-2021.csv' => 6, 'bpe-ep-2020-2021.csv' => 6,
            'bsa-abm-2020-2021.csv' => 8, 'bsa-abm-ep-2020-2021.csv' => 6, 'bsa-non-abm-2020-2021.csv' => 9, 'bsa-non-abm-ep-2020-2021.csv' => 6,
            'bsba-fm-2020-2021.csv' => 0, 'bsba-fm-ep-2020-2021.csv' => 0, 'bsba-fm-non-abm-2020-2021.csv' => 5, 'bsba-fm-non-abm-ep-2020-2021.csv' => 4,
            'bsentrep-2020-2021.csv' => 0, 'bsentrep-ep-2020-2021.csv' => 0, 'bsentrep-non-abm-2020-2021.csv' => 5, 'bsentrep-non-abm-ep-2020-2021.csv' => 4,
            'bsit-2020-2021.csv' => 9, 'bsit-ep-2020-2021.csv' => 8,
        ];
        foreach ($printed as $file => $count) {
            $rows = collect(CurriculumImportService::readCsv(database_path("data/curricula/{$file}")));
            $this->assertSame($count, $rows->where('term', 'summer')->count(), $file);
        }
        $bsa = collect(CurriculumImportService::readCsv(database_path('data/curricula/bsa-abm-2020-2021.csv')));
        $this->assertSame(['AECC 012', 'PWC 002', 'GECC 006'], $bsa->where('year', '1')->where('term', 'summer')->pluck('code')->values()->all());
    }

    public function test_loads_each_course_curriculum_with_prerequisites_and_electives(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        foreach (CollegeBusinessCurriculaSeeder::curricula() as [, $code]) {
            Program::query()->create(['code' => $code, 'name' => $code, 'department' => Department::College,
                'major' => str_contains($code, 'FM') ? 'FINANCIAL MANAGEMENT' : null]);
        }

        $this->seed(CollegeBusinessCurriculaSeeder::class);
        $this->seed(CollegeBusinessCurriculaSeeder::class);

        $this->assertSame(16, Curriculum::query()->where('department', Department::College)->count());

        $bsba = Curriculum::query()->whereHas('program', fn ($q) => $q->where('code', 'BSBA FM'))->sole();
        $this->assertSame([ClassSchedule::Regular, '2020-2021', 146.0], [$bsba->class_schedule, $bsba->effective_school_year, $bsba->totalUnits()]);
        $line = fn (Curriculum $c, string $code) => $c->subjects()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
        $this->assertSame(['GEPE 001'], $line($bsba, 'GEPE 002')->prerequisites->pluck('code')->all());
        $this->assertSame(['FMEL 001'], $line($bsba, 'FMEL 001A')->options->pluck('code')->all());
        $this->assertSame(['GEEL 001', 'GEEL 001B', 'GEEL 001C'], $line($bsba, 'GEEL 001A')->options->pluck('code')->sort()->values()->all());
        $this->get(CurriculumResource::getUrl('view', ['record' => $bsba]))->assertOk()->assertSee('FINANCIAL MANAGEMENT');

        $bmmaEvening = Curriculum::query()->whereHas('program', fn ($q) => $q->where('code', 'BMMA-EP'))->sole();
        $this->assertSame(ClassSchedule::Evening, $bmmaEvening->class_schedule);
        $this->assertSame(['MMACC 005', 'MMACC 006'], $line($bmmaEvening, 'MMAPC 002')->prerequisites->pluck('code')->sort()->values()->all());
    }
}
