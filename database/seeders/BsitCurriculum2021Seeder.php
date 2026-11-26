<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * BSIT curriculum year 2021-2022, first year (as on the school's prospectus).
 * Run once: php artisan db:seed --class=BsitCurriculum2021Seeder
 * Skips if the BSIT 2021-2022 curriculum already exists.
 */
class BsitCurriculum2021Seeder extends Seeder
{
    /** [code, title, lec hours, lab hours, lec units, lab units, group, prerequisite?] */
    private const FIRST_YEAR = [
        'first_semester' => [
            ['ITCC 001', 'Introduction to Computing', 36, 18, 2, 1, 'Basic ITE Core Courses'],
            ['ITCC 002', 'Computer Programming 1', 36, 18, 2, 1, 'Basic ITE Core Courses'],
            ['GECC 001', 'Understanding the Self', 54, 0, 3, 0, 'General Education Courses'],
            ['GECC 002', 'Purposive Communication', 54, 0, 3, 0, 'General Education Courses'],
            ['PWC 001', 'Peace Education and Spirituality', 54, 0, 3, 0, 'Institutional and Institutional Professional Requirements'],
            ['GEPE 001', 'Movement Enhancement', 36, 0, 2, 0, 'PE'],
            ['NSTP 001', 'National Service Training Program 1', 54, 0, 3, 0, 'NSTP'],
            ['GECC 006', 'Art Appreciation', 54, 0, 3, 0, 'General Education Courses'],
        ],
        'second_semester' => [
            ['ITCC 003', 'Computer Programming 2', 36, 18, 2, 1, 'Basic ITE Core Courses', 'ITCC 002'],
            ['GECC 003', 'Readings in Philippine History', 54, 0, 3, 0, 'General Education Courses'],
            ['GECC 004', 'Mathematics in the Modern World', 54, 0, 3, 0, 'General Education Courses'],
            ['GECC 005', 'Ethics', 54, 0, 3, 0, 'General Education Courses'],
            ['PWC 002', 'Personality Development and Individual Responsibility', 54, 0, 3, 0, 'Institutional and Institutional Professional Requirements'],
            ['GEPE 002', 'Fitness Exercises', 36, 0, 2, 0, 'PE', 'GEPE 001'],
            ['NSTP 002', 'National Service Training Program 2', 54, 0, 3, 0, 'NSTP'],
            ['GEEL 001A', 'GE Elective 1', 54, 0, 3, 0, 'GE Electives'],
        ],
        'summer' => [
            ['ITBC 002', 'Pre-Calculus', 54, 0, 3, 0, 'Basic ITE Core Courses'],
            ['ITBC 003', 'General Biology', 36, 18, 2, 1, 'Basic ITE Core Courses'],
            ['ITBC 004', 'General Chemistry', 36, 18, 2, 1, 'Basic ITE Core Courses'],
            ['ITBC 005', 'Physics', 36, 18, 2, 1, 'Basic ITE Core Courses'],
        ],
    ];

    public function run(): void
    {
        $program = Program::query()->firstOrCreate(
            ['code' => 'BSIT'],
            ['name' => 'Bachelor of Science in Information Technology', 'department' => Department::College],
        );

        if (Curriculum::query()->where('program_id', $program->id)->where('effective_school_year', '2021-2022')->whereNull('major')->exists()) {
            return;
        }

        $firstYear = GradeLevel::query()->where('code', 'COL1')->firstOrFail();

        DB::transaction(function () use ($program, $firstYear) {
            $curriculum = Curriculum::query()->create([
                'program_id' => $program->id,
                'code' => 'BSIT-2021',
                'name' => 'BSIT Curriculum 2021-2022',
                'effective_school_year' => '2021-2022',
                'is_active' => true,
            ]);

            foreach (self::FIRST_YEAR as $term => $subjects) {
                foreach ($subjects as $order => $row) {
                    $subject = Subject::query()->updateOrCreate(['code' => $row[0]], [
                        'name' => $row[1], 'department' => Department::College,
                        'lec_hours' => $row[2], 'lab_hours' => $row[3], 'lec_units' => $row[4], 'lab_units' => $row[5],
                        'subject_group' => $row[6], 'is_active' => true,
                    ]);

                    $line = $curriculum->subjects()->create([
                        'grade_level_id' => $firstYear->id,
                        'term_type' => TermType::from($term),
                        'subject_id' => $subject->id,
                        'sort_order' => $order + 1,
                    ]);

                    if (isset($row[7])) {
                        $line->prerequisites()->attach(Subject::query()->where('code', $row[7])->value('id'));
                    }
                }
            }
        });
    }
}
