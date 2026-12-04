<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\CurriculumImportService;
use Illuminate\Database\Seeder;

/**
 * College curricula from the old system ("E:\CURRICULUM TED" PDFs), kept in database/data/curricula: BMMA (2021-2022),
 * BPE, BSA (ABM / Non-ABM), BSBA major in Financial Management (ABM / Non-ABM) and BSEntrep (ABM / Non-ABM)
 * (2020-2021), each Regular and Evening, for the matching course. Subjects, units, hours and prerequisites as printed;
 * the elective slots (GE Electives, Electives 1-4) with the subjects that may be taken for them. Safe to re-run.
 *
 *   php artisan db:seed --class=CollegeBusinessCurriculaSeeder
 */
class CollegeBusinessCurriculaSeeder extends Seeder
{
    /**
     * @return array<int, array{0: string, 1: string, 2: ClassSchedule, 3: string, 4: array<string, array<int, array{0: string, 1: string, 2: float, 3: float, 4: float, 5: float}>>}>
     *         [csv file, course code, class, curriculum year, elective slot code => options [code, title, lec hrs, lab hrs, lec units, lab units]]
     */
    public static function curricula(): array
    {
        return [
        ['bmma-2021-2022.csv', 'BMMA', ClassSchedule::Regular, '2021-2022', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bmma-ep-2021-2022.csv', 'BMMA-EP', ClassSchedule::Evening, '2021-2022', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bpe-2020-2021.csv', 'BPE', ClassSchedule::Regular, '2020-2021', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bpe-ep-2020-2021.csv', 'BPE-EP', ClassSchedule::Evening, '2020-2021', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsa-abm-2020-2021.csv', 'BSA- ABM', ClassSchedule::Regular, '2020-2021', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People      and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsa-abm-ep-2020-2021.csv', 'BSA- ABM EP', ClassSchedule::Evening, '2020-2021', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsa-non-abm-2020-2021.csv', 'BSA- NON ABM', ClassSchedule::Regular, '2020-2021', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People      and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsa-non-abm-ep-2020-2021.csv', 'BSA- NON ABM EP', ClassSchedule::Evening, '2020-2021', [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsba-fm-2020-2021.csv', 'BSBA FM', ClassSchedule::Regular, '2020-2021', [
            'FMEL 001A' => [
                ['FMEL 001', 'Public Finance', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 002A' => [
                ['FMEL 002', 'Cooperative Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 003A' => [
                ['FMEL 003', 'Entrepreneurial Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 004A' => [
                ['FMEL 004', 'Treasury Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsba-fm-ep-2020-2021.csv', 'BSBA - EP FM', ClassSchedule::Evening, '2020-2021', [
            'FMEL 001A' => [
                ['FMEL 001', 'Public Finance', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 002A' => [
                ['FMEL 002', 'Cooperative Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 003A' => [
                ['FMEL 003', 'Entrepreneurial Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 004A' => [
                ['FMEL 004', 'Treasury Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsba-fm-non-abm-2020-2021.csv', 'BSBA (NON- ABM) BSBA- FM (NON- ABM)', ClassSchedule::Regular, '2020-2021', [
            'FMEL 001A' => [
                ['FMEL 001', 'Public Finance', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 002A' => [
                ['FMEL 002', 'Cooperative Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 003A' => [
                ['FMEL 003', 'Entrepreneurial Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 004A' => [
                ['FMEL 004', 'Treasury Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsba-fm-non-abm-ep-2020-2021.csv', 'BSBA-EP Non- ABM BSBA-FM (NON-ABM) EVENING', ClassSchedule::Evening, '2020-2021', [
            'FMEL 001A' => [
                ['FMEL 001', 'Public Finance', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 002A' => [
                ['FMEL 002', 'Cooperative Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 003A' => [
                ['FMEL 003', 'Entrepreneurial Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'FMEL 004A' => [
                ['FMEL 004', 'Treasury Management', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsentrep-2020-2021.csv', 'BS Entrep', ClassSchedule::Regular, '2020-2021', [
            'ENEL 001A' => [
                ['ENEL 001', 'Franchising (BS Entrep)', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 002A' => [
                ['ENEL 002', 'Export Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 003A' => [
                ['ENEL 003', 'Entrepreneurial Marketing Strategies', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 004A' => [
                ['ENEL 004', 'Direct Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsentrep-ep-2020-2021.csv', 'BS Entrep - EP', ClassSchedule::Evening, '2020-2021', [
            'ENEL 001A' => [
                ['ENEL 001', 'Franchising (BS Entrep)', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 002A' => [
                ['ENEL 002', 'Export Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 003A' => [
                ['ENEL 003', 'Entrepreneurial Marketing Strategies', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 004A' => [
                ['ENEL 004', 'Direct Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsentrep-non-abm-2020-2021.csv', 'BSE (NON- ABM)', ClassSchedule::Regular, '2020-2021', [
            'ENEL 001A' => [
                ['ENEL 001', 'Franchising (BS Entrep)', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 002A' => [
                ['ENEL 002', 'Export Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 003A' => [
                ['ENEL 003', 'Entrepreneurial Marketing Strategies', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 004A' => [
                ['ENEL 004', 'Direct Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ['bsentrep-non-abm-ep-2020-2021.csv', 'BSE-EP Non- ABM', ClassSchedule::Evening, '2020-2021', [
            'ENEL 001A' => [
                ['ENEL 001', 'Franchising (BS Entrep)', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 002A' => [
                ['ENEL 002', 'Export Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 003A' => [
                ['ENEL 003', 'Entrepreneurial Marketing Strategies', 54.0, 0.0, 3.0, 0.0],
            ],
            'ENEL 004A' => [
                ['ENEL 004', 'Direct Marketing', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 001C', 'GE Elective 1 (People and the Earth\'s Ecosystem)', 54.0, 0.0, 3.0, 0.0],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)', 54.0, 0.0, 3.0, 0.0],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)', 54.0, 0.0, 3.0, 0.0],
            ],
        ]],
        ];
    }

    public function run(): void
    {
        $import = app(CurriculumImportService::class);
        foreach (self::curricula() as [$file, $courseCode, $class, $schoolYear, $electives]) {
            $program = Program::query()->where('code', $courseCode)->first();
            if (! $program) {
                $this->command?->warn("Course {$courseCode} not found; {$file} is skipped.");

                continue;
            }

            // Elective options are subjects too (added when missing, with the slot's hours and units).
            foreach ($electives as $options) {
                foreach ($options as [$code, $title, $lecHours, $labHours, $lecUnits, $labUnits]) {
                    Subject::query()->firstOrCreate(['code' => $code], [
                        'name' => $title, 'department' => Department::College, 'is_active' => true,
                        'lec_hours' => $lecHours, 'lab_hours' => $labHours, 'lec_units' => $lecUnits, 'lab_units' => $labUnits,
                    ]);
                }
            }

            $rows = CurriculumImportService::readCsv(database_path("data/curricula/{$file}"));
            $options = array_map(fn (array $list) => array_column($list, 0), $electives);
            $curriculum = $import->import($program, $class, $schoolYear, $rows, $options);
            $this->command?->info("{$curriculum->code}: {$curriculum->subjects->count()} subjects.");
            foreach ($import->notes as $note) {
                $this->command?->line("  {$note}");
            }
        }
    }
}
