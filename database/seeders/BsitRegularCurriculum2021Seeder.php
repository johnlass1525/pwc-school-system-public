<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * BSIT, College Regular, curriculum year 2021-2022 (from the school's prospectus, "COURSES CURRICULUM.pdf").
 * Safe to re-run: creates or updates the curriculum, its subjects, prerequisites and elective options.
 *
 *   php artisan db:seed --class=BsitRegularCurriculum2021Seeder
 */
class BsitRegularCurriculum2021Seeder extends Seeder
{
    /**
     * Year level code => term => rows of [code, title, lec hrs, lab hrs, lec units, lab units, prerequisites[]].
     */
    private const CURRICULUM = [
        'COL1' => [
            'first_semester' => [
                ['ITCC 001', 'Introduction to Computing', 36, 18, 2, 1, []],
                ['ITCC 002', 'Computer Programming 1', 36, 18, 2, 1, []],
                ['GECC 001', 'Understanding the Self', 54, 0, 3, 0, []],
                ['GECC 002', 'Purposive Communication', 54, 0, 3, 0, []],
                ['PWC 001', 'Peace Education and Spirituality', 54, 0, 3, 0, []],
                ['GEPE 001', 'Movement Enhancement', 36, 0, 2, 0, []],
                ['NSTP 001', 'National Service Training Program 1', 54, 0, 3, 0, []],
                ['GECC 006', 'Art Appreciation', 54, 0, 3, 0, []],
            ],
            'second_semester' => [
                ['ITCC 003', 'Computer Programming 2', 36, 18, 2, 1, ['ITCC 002']],
                ['GECC 003', 'Readings in Philippine History', 54, 0, 3, 0, []],
                ['GECC 004', 'Mathematics in the Modern World', 54, 0, 3, 0, []],
                ['GECC 005', 'Ethics', 54, 0, 3, 0, []],
                ['PWC 002', 'Personality Development and Individual Responsibility', 54, 0, 3, 0, []],
                ['GEPE 002', 'Fitness Exercises', 36, 0, 2, 0, ['GEPE 001']],
                ['NSTP 002', 'National Service Training Program 2', 54, 0, 3, 0, []],
                ['GEEL 001A', 'GE Elective 1', 54, 0, 3, 0, []],
            ],
            'summer' => [
                ['ITBC 002', 'Pre-Calculus', 54, 0, 3, 0, []],
                ['ITBC 003', 'General Biology', 36, 18, 2, 1, []],
                ['ITBC 004', 'General Chemistry', 36, 18, 2, 1, []],
                ['ITBC 005', 'Physics', 36, 18, 2, 1, []],
            ],
        ],
        'COL2' => [
            'first_semester' => [
                ['ITCC 004', 'Data Structure and Algorithms', 36, 18, 2, 1, ['ITCC 003']],
                ['ITDC 002', 'Object Oriented Programming', 36, 18, 2, 1, ['ITCC 003']],
                ['ITCC 005', 'Information Management 1', 36, 18, 2, 1, ['ITCC 003']],
                ['ITPC 009', 'Discrete Mathematics', 54, 0, 3, 0, []],
                ['GECC 007', 'The Contemporary World', 54, 0, 3, 0, []],
                ['GECC 008', 'Science, Technology and Society', 54, 0, 3, 0, []],
                ['PWC 003', 'Philwomenian Identity', 54, 0, 3, 0, []],
                ['GEPE 003', 'Dance Theatre', 36, 0, 2, 0, ['GEPE 002', 'GEPE 001']],
            ],
            'second_semester' => [
                ['ITDC 001', 'Web Systems and Technologies', 36, 18, 2, 1, ['ITCC 001']],
                ['ITPC 001', 'Networking 1', 36, 18, 2, 1, ['ITCC 004']],
                ['ITPC 002', 'Social and Professional Issues', 54, 0, 3, 0, ['ITCC 001']],
                ['ITPC 011', 'Quantitative Methods', 54, 0, 3, 0, []],
                ['GECC 009', 'Life and Works of Rizal', 54, 0, 3, 0, []],
                ['GEEL 002A', 'GE Elective 2', 54, 0, 3, 0, []],
                ['GEEL 003', 'The Entrepreneurial Mind', 54, 0, 3, 0, []],
                ['GEPE 004', 'Sports Nutrition', 36, 0, 2, 0, ['GEPE 001', 'GEPE 002']],
            ],
            'summer' => [
                ['ITPC 003', 'Integrative Programming and Technologies 1', 36, 18, 2, 1, ['ITDC 002']],
                ['ITCC 006', 'Application Development and Emerging Technology', 36, 18, 2, 1, ['ITCC 003']],
            ],
        ],
        'COL3' => [
            'first_semester' => [
                ['ITPC 016', 'Information Management 2', 36, 18, 2, 1, ['ITCC 005']],
                ['ITPC 006', 'Networking 2', 36, 18, 2, 1, ['ITPC 001']],
                ['ITPC 021', 'Human Computer Interaction 1', 36, 18, 2, 1, ['ITCC 002']],
                ['ITDC 004', 'I.T Project Management', 54, 0, 3, 0, []],
                ['ITDC 005', 'Operating Systems Application', 36, 18, 2, 1, ['ITCC 004']],
                ['ITDC 003', 'Accounting Principles', 54, 0, 3, 0, []],
                ['ITPC 017', 'Systems Administration and Maintainance 1', 36, 18, 2, 1, ['ITPC 001']],
            ],
            'second_semester' => [
                ['PWCIT 005', 'Human Computer Interaction 2', 36, 18, 2, 1, ['ITPC 021']],
                ['ITDC 010', 'Systems Development', 36, 18, 2, 1, ['ITCC 005']],
                ['ITPC 005', 'Systems Integration and Architecture 1', 36, 18, 2, 1, ['ITPC 003']],
                ['ITPC 007', 'Information Assurance and Security 1', 36, 18, 2, 1, ['ITPC 016']],
                ['PWCIT 002', 'Technopreneurship', 36, 18, 2, 1, []],
                ['PWCIT 004', 'Customer Relationships Development', 54, 0, 3, 0, []],
                ['PWC 004', 'Institutional Management Enterprise', 54, 0, 3, 0, ['GEEL 003']],
            ],
            'summer' => [
                ['ITPC 019', 'Capstone Project & Research 1', 54, 0, 3, 0, []],
                ['ITPC 008', 'Information Assurance and Security 2', 36, 18, 2, 1, ['ITPC 007']],
                ['ITEC 005', 'Elective 1', 36, 18, 2, 1, []],
            ],
        ],
        'COL4' => [
            'first_semester' => [
                ['ITPC 020', 'Capstone Project & Research 2', 36, 18, 2, 1, ['ITPC 019']],
                ['ITEC 006', 'Elective 2', 36, 18, 2, 1, []],
                ['ITEC 007', 'Elective 3', 36, 18, 2, 1, []],
                ['ITEC 008', 'Elective 4', 36, 18, 2, 1, []],
            ],
            'second_semester' => [
                ['ITPC 014', 'Practicum', 18, 90, 1, 5, []],
            ],
        ],
    ];

    /** Elective slot code => options [code, title] (same hours/units as the slot). */
    private const ELECTIVE_OPTIONS = [
        'GEEL 001A' => [
            ['GEEL 001', 'Gender and Society'],
            ['GEEL 001B', 'GE Elective 1 (Environmental Science)'],
            ['GEEL 001C', "GE Elective 1 (People and the Earth's Ecosystem)"],
        ],
        'GEEL 002A' => [
            ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)'],
            ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)'],
            ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)'],
        ],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $program = Program::query()->firstOrCreate(
                ['code' => 'BSIT'],
                ['name' => 'Bachelor of Science in Information Technology', 'department' => Department::College],
            );

            $curriculum = Curriculum::query()->firstOrCreate(
                ['program_id' => $program->id, 'class_schedule' => ClassSchedule::Regular, 'effective_school_year' => '2021-2022', 'major' => null],
                ['code' => 'BSIT-2021', 'name' => 'BSIT Curriculum 2021-2022', 'is_active' => true],
            );

            $subjects = [];
            foreach (self::CURRICULUM as $levelCode => $terms) {
                $level = GradeLevel::query()->where('code', $levelCode)->firstOrFail();

                foreach ($terms as $term => $rows) {
                    foreach ($rows as $order => [$code, $title, $lecHrs, $labHrs, $lecUnits, $labUnits]) {
                        $subjects[$code] = $this->subject($code, $title, $lecHrs, $labHrs, $lecUnits, $labUnits);

                        CurriculumSubject::query()->updateOrCreate(
                            ['curriculum_id' => $curriculum->id, 'subject_id' => $subjects[$code]->id],
                            ['grade_level_id' => $level->id, 'term_type' => TermType::from($term), 'sort_order' => $order + 1],
                        );
                    }
                }
            }

            // Prerequisites and elective options, once every subject exists.
            foreach (self::CURRICULUM as $terms) {
                foreach ($terms as $rows) {
                    foreach ($rows as [$code, , , , , , $prerequisites]) {
                        $line = $curriculum->subjects()->where('subject_id', $subjects[$code]->id)->firstOrFail();
                        $line->prerequisites()->sync(collect($prerequisites)->map(fn ($p) => $subjects[$p]->id));

                        $options = collect(self::ELECTIVE_OPTIONS[$code] ?? [])
                            ->map(fn ($o) => $this->subject($o[0], $o[1], 54, 0, 3, 0)->id);
                        $line->options()->sync($options);
                    }
                }
            }
        });
    }

    private function subject(string $code, string $title, float $lecHrs, float $labHrs, float $lecUnits, float $labUnits): Subject
    {
        return Subject::query()->updateOrCreate(['code' => $code], [
            'name' => $title,
            'department' => Department::College,
            'lec_hours' => $lecHrs,
            'lab_hours' => $labHrs,
            'lec_units' => $lecUnits,
            'lab_units' => $labUnits,
            'subject_group' => self::group($code),
            'is_active' => true,
        ]);
    }

    /** Subject group from the code prefix (editable later under Subjects). */
    private static function group(string $code): string
    {
        return match (strtok($code, ' ')) {
            'ITCC', 'ITBC' => 'Basic ITE Core Courses',
            'ITPC', 'ITDC' => 'Professional Courses',
            'ITEC' => 'Electives',
            'GECC' => 'General Education Courses',
            'GEEL' => 'GE Electives',
            'GEPE' => 'PE',
            'NSTP' => 'NSTP',
            default => 'Institutional and Institutional Professional Requirements', // PWC, PWCIT
        };
    }
}
