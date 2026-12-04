<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Senior High Grade 11, 1st Semester, CY 2026-2027 ("G11-ACADEMIC.pdf", "G11-TECH PRO.pdf"): the Academics and Tech
 * Pro strands, Private and Public curricula with the same subjects (user decision 2026-12-04). 80 hours each; the
 * lists give no units. Subject details (category, group, class size) from the school's subject listing.
 *
 * Also (user decisions 2026-12-04): the unused college subject TPC1 "Global Tourism, Geography & Culture" becomes
 * TPC1-COL so TPC1 is the Tech Pro subject, and the sample STEM-INITIAL curriculum is closed to new students.
 *
 *   php artisan db:seed --class=SeniorHighGrade11Curricula20262027Seeder
 */
class SeniorHighGrade11Curricula20262027Seeder extends Seeder
{
    private const SCHOOL_YEAR = '2026-2027';

    /** @var array<string, array{group: string, subjects: array<int, array{0: string, 1: string}>}> strand code => subjects */
    private const STRANDS = [
        'ACADEMICS' => ['group' => 'ACAD', 'subjects' => [
            ['AC1', 'Mabisang Komunikasyon/ Effective Communication'],
            ['AC2', 'General Mathematics'],
            ['AC3', 'General Science'],
            ['AC4', 'Life & Career Skills'],
            ['AC5', 'Pag-aaral ng Kasaysayan at Lipunang Pilipino'],
        ]],
        'TECH PRO' => ['group' => 'TECH PRO', 'subjects' => [
            ['TPC1', 'Mabisang Komunikasyon/ Effective Communication'],
            ['TPC2', 'General Mathematics'],
            ['TPC3', 'General Science'],
            ['TPC4', 'Life & Career Skills'],
            ['TPC5', 'Pag-aaral ng Kasaysayan at Lipunang Pilipino'],
        ]],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            // The college subject that held TPC1 moves aside (it is in no curriculum, enrollment or schedule).
            Subject::query()->where('code', 'TPC1')->where('department', Department::College)->first()?->update(['code' => 'TPC1-COL']);

            $grade11 = GradeLevel::query()->where('code', 'G11')->firstOrFail();

            foreach (self::STRANDS as $strandCode => $strand) {
                $program = Program::query()->where('code', $strandCode)->where('department', Department::SeniorHigh)->firstOrFail();
                $subjectIds = [];
                foreach ($strand['subjects'] as [$code, $name]) {
                    $subjectIds[] = Subject::query()->updateOrCreate(['code' => $code], [
                        'name' => $name, 'department' => Department::SeniorHigh, 'category' => 'Lec./Lab.',
                        'subject_group' => $strand['group'], 'min_students' => 1, 'max_students' => 250,
                        'lec_hours' => 80, 'lab_hours' => 0, 'is_active' => true,
                    ])->id;
                }

                foreach ([ClassSchedule::Private, ClassSchedule::Public] as $schedule) {
                    $suggested = Curriculum::suggestCodeAndName($program, null, self::SCHOOL_YEAR, $schedule);
                    $curriculum = Curriculum::query()->updateOrCreate(
                        ['program_id' => $program->id, 'class_schedule' => $schedule, 'effective_school_year' => self::SCHOOL_YEAR, 'major' => null],
                        ['code' => $suggested['code'], 'name' => $suggested['name'], 'is_active' => true,
                            'notes' => 'Grade 11, 1st Semester, from the school\'s curriculum list.'],
                    );
                    foreach ($subjectIds as $order => $subjectId) {
                        $curriculum->subjects()->updateOrCreate(
                            ['grade_level_id' => $grade11->id, 'subject_id' => $subjectId],
                            ['term_type' => TermType::FirstSemester, 'sort_order' => $order + 1],
                        );
                    }
                }
            }

            Curriculum::query()->where('code', 'STEM-INITIAL')->update(['is_active' => false]);
        });
    }
}
