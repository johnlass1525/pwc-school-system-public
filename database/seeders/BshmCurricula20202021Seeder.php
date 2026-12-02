<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Services\CurriculumImportService;
use Illuminate\Database\Seeder;

/**
 * BSHM curricula 2020-2021 from the old system (E:\BSHM CURR.pdf, E:\BSHM CURR evening.pdf), kept in
 * database/data/curricula: Regular (BSHM, 1st-4th year) and Evening (BSHM - EP, 1st-5th year), 60 subjects and
 * 176 units each, with prerequisites and the GE elective options. Safe to re-run.
 */
class BshmCurricula20202021Seeder extends Seeder
{
    /** Elective slots and the subjects that may be taken for them (the PDFs' elective subject list). */
    public const ELECTIVES = [
        'GEEL 001A' => ['GEEL 001', 'GEEL 001B', 'GEEL 001C'],
        'GEEL 002A' => ['GEEL 002', 'GEEL 002B', 'GEEL 002C'],
    ];

    public function run(): void
    {
        $import = app(CurriculumImportService::class);
        foreach ([['BSHM', ClassSchedule::Regular, 'regular'], ['BSHM - EP', ClassSchedule::Evening, 'evening']] as [$code, $class, $file]) {
            $program = Program::query()->where('code', $code)->first();
            if (! $program) {
                $this->command?->warn("Course {$code} not found; its curriculum is skipped.");

                continue;
            }
            $rows = CurriculumImportService::readCsv(database_path("data/curricula/bshm-2020-2021-{$file}.csv"));
            $curriculum = $import->import($program, $class, '2020-2021', $rows, self::ELECTIVES);
            $this->command?->info("{$curriculum->code}: {$curriculum->subjects->count()} subjects.");
            foreach ($import->notes as $note) {
                $this->command?->line("  {$note}");
            }
        }
    }
}
