<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\CurriculumImportService;
use Illuminate\Database\Seeder;

/**
 * College curricula 2020-2021 from the old system, second batch ("E:\CURRICULUM TED\2nd batch" PDFs, user request
 * 2026-12-18), kept in database/data/curricula: BS Psychology (STEM, HUMMS, Non-STEM/HUMMS), BSEd major in Mathematics
 * and in Values Education, and BS Tourism Management, each Regular and Evening, on the matching course. Subjects, hours,
 * units, prerequisites and Summer terms as printed; GE Elective 1 and 2 with their options. (BSHM, also in the batch,
 * is BshmCurricula20202021Seeder and already matches.) The course fees are the courses' own fee lists; subject fees
 * apply by subject category. Safe to re-run.
 *
 *   php artisan db:seed --class=CollegeCurricula2ndBatchSeeder
 */
class CollegeCurricula2ndBatchSeeder extends Seeder
{
    public const SCHOOL_YEAR = '2020-2021';

    /** @return array<int, array{0: string, 1: string, 2: ClassSchedule}> [csv file, course code, class] */
    public static function curricula(): array
    {
        return [
            ['bspsych-stem-2020-2021.csv', 'BS PSYCH (STEM)', ClassSchedule::Regular],
            ['bspsych-stem-ep-2020-2021.csv', 'BS PSYCH EP (STEM)', ClassSchedule::Evening],
            ['bspsych-humms-2020-2021.csv', 'BS PSYCH (HUMMS)', ClassSchedule::Regular],
            ['bspsych-humms-ep-2020-2021.csv', 'BS PSYCH EP (HUMMS)', ClassSchedule::Evening],
            ['bspsych-non-stem-humms-2020-2021.csv', 'BS PSYCH (NON- STEM/HUMMS)', ClassSchedule::Regular],
            ['bspsych-non-stem-humms-ep-2020-2021.csv', 'BS PSYCH EP (Non- STEM/HUMMS)', ClassSchedule::Evening],
            ['bsed-math-2020-2021.csv', 'BSED MATH', ClassSchedule::Regular],
            ['bsed-math-ep-2020-2021.csv', 'BSED - EVENING MATH', ClassSchedule::Evening],
            ['bsed-values-2020-2021.csv', 'BSED VE', ClassSchedule::Regular],
            ['bsed-values-ep-2020-2021.csv', 'BSED - EVENING VE', ClassSchedule::Evening],
            ['bstm-2020-2021.csv', 'BSTM', ClassSchedule::Regular],
            ['bstm-ep-2020-2021.csv', 'BSTM - EP', ClassSchedule::Evening],
        ];
    }

    /** @var array<string, array<int, array{0: string, 1: string}>> elective slot => options [code, title], as printed */
    public const ELECTIVES = [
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

    public function run(): void
    {
        foreach (self::ELECTIVES as $options) {
            foreach ($options as [$code, $title]) {
                Subject::query()->firstOrCreate(['code' => $code], [
                    'name' => $title, 'department' => Department::College, 'is_active' => true,
                    'lec_hours' => 54, 'lab_hours' => 0, 'lec_units' => 3, 'lab_units' => 0,
                ]);
            }
        }
        $options = array_map(fn (array $list) => array_column($list, 0), self::ELECTIVES);

        $import = app(CurriculumImportService::class);
        foreach (self::curricula() as [$file, $courseCode, $class]) {
            $program = Program::query()->where('code', $courseCode)->first();
            if (! $program) {
                $this->command?->warn("Course {$courseCode} not found; {$file} is skipped.");

                continue;
            }
            $rows = CurriculumImportService::readCsv(database_path("data/curricula/{$file}"));
            $curriculum = $import->import($program, $class, self::SCHOOL_YEAR, $rows, $options);
            $this->command?->info("{$curriculum->code}: {$curriculum->subjects->count()} subjects.");
            foreach ($import->notes as $note) {
                $this->command?->line("  {$note}");
            }
        }
    }
}
