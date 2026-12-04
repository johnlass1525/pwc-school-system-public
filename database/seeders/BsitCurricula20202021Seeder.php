<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\CurriculumImportService;
use Illuminate\Database\Seeder;

/**
 * BSIT curricula, curriculum year 2020-2021, from the old system ("BSIT.pdf" and "BSIT (EVENING).pdf"), kept in
 * database/data/curricula: Regular (4 years) on the BSIT course and Evening (5 years) on BSIT - EP, 61 subjects and
 * 182 units each, with prerequisites as printed and the GE Elective 1 and 2 options. Adds the two courses when missing.
 * Replaced the 2021-2022 BSIT curricula (user decision 2026-12-04). Safe to re-run.
 *
 *   php artisan db:seed --class=BsitCurricula20202021Seeder
 */
class BsitCurricula20202021Seeder extends Seeder
{
    public const SCHOOL_YEAR = '2020-2021';

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: ClassSchedule}> [csv file, course code, course name, class]
     */
    public static function curricula(): array
    {
        return [
            ['bsit-2020-2021.csv', 'BSIT', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', ClassSchedule::Regular],
            ['bsit-ep-2020-2021.csv', 'BSIT - EP', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY (EVENING PROGRAM)', ClassSchedule::Evening],
        ];
    }

    /** @return array<string, array<int, array{0: string, 1: string}>> elective slot code => options [code, title] */
    public static function electives(): array
    {
        return [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society'],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)'],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)'],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)'],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)'],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)'],
            ],
        ];
    }

    public function run(): void
    {
        foreach (self::electives() as $options) {
            foreach ($options as [$code, $title]) {
                Subject::query()->firstOrCreate(['code' => $code], [
                    'name' => $title, 'department' => Department::College, 'is_active' => true,
                    'lec_hours' => 54, 'lab_hours' => 0, 'lec_units' => 3, 'lab_units' => 0,
                ]);
            }
        }

        $import = app(CurriculumImportService::class);
        $options = array_map(fn (array $list) => array_column($list, 0), self::electives());
        foreach (self::curricula() as [$file, $courseCode, $courseName, $class]) {
            $program = Program::query()->firstOrCreate(['code' => $courseCode], [
                'name' => $courseName, 'classification' => 'Baccalaureate', 'offering' => 'College',
                'class_schedule' => $class, 'department' => Department::College, 'is_active' => true,
            ]);

            $rows = CurriculumImportService::readCsv(database_path("data/curricula/{$file}"));
            $curriculum = $import->import($program, $class, self::SCHOOL_YEAR, $rows, $options);
            $this->command?->info("{$curriculum->code}: {$curriculum->subjects->count()} subjects.");
            foreach ($import->notes as $note) {
                $this->command?->line("  {$note}");
            }
        }
    }
}
