<?php

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\CurriculumImportService;
use Database\Seeders\BsitCurricula20202021Seeder;
use Database\Seeders\CollegeBusinessCurriculaSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The college curricula loaded from the old system had their Summer subjects under the 2nd Semester of the same year.
 * The curriculum CSVs now follow the printed curricula ("CURRICULUM TED" PDFs, user request 2026-12-18); this moves
 * those subjects to Summer in curricula already loaded, without touching anything else edited since. 81 subjects in
 * BMMA, BPE, BSA (ABM / non-ABM), BSBA and BS Entrep (non-ABM) and BSIT, regular and evening.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('curriculum_subjects')) {
            return;
        }
        $levels = GradeLevel::query()->where('department', Department::College)->pluck('id', 'code');
        $sources = [
            ...array_map(fn (array $c) => [$c[0], $c[1], $c[3], BsitCurricula20202021Seeder::SCHOOL_YEAR], BsitCurricula20202021Seeder::curricula()),
            ...array_map(fn (array $c) => [$c[0], $c[1], $c[2], $c[3]], CollegeBusinessCurriculaSeeder::curricula()),
        ];
        foreach ($sources as [$file, $courseCode, $class, $schoolYear]) {
            $program = Program::query()->where('code', $courseCode)->first();
            $curriculum = $program ? Curriculum::query()->where(['program_id' => $program->id, 'class_schedule' => $class, 'effective_school_year' => $schoolYear])
                ->whereNull('major')->first() : null;
            if (! $curriculum) {
                continue;
            }
            $order = [];
            foreach (CurriculumImportService::readCsv(database_path("data/curricula/{$file}")) as $row) {
                if ($row['term'] !== 'summer') {
                    continue;
                }
                $levelId = $levels['COL'.$row['year']] ?? null;
                $subjectId = Subject::query()->where('code', $row['code'])->value('id');
                $order[$levelId] = ($order[$levelId] ?? 0) + 1;
                CurriculumSubject::query()->where(['curriculum_id' => $curriculum->id, 'subject_id' => $subjectId, 'grade_level_id' => $levelId])
                    ->where('term_type', '!=', 'summer')
                    ->update(['term_type' => 'summer', 'sort_order' => $order[$levelId]]);
            }
        }
    }

    public function down(): void
    {
        // Keep the printed arrangement.
    }
};
