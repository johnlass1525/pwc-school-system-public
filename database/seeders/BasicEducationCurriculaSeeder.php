<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Pre-Nursery to Grade 10 curricula from the school's lists ("CURR BED TO SHS" PDFs, one per grade level): one
 * Preschool, one Elementary and one Junior High curriculum, each listing its grade levels' subjects for the full year.
 * Hours are per week as printed; a blank unit is 0. Safe to run again (subjects and lines are not duplicated).
 *
 *   php artisan db:seed --class=BasicEducationCurriculaSeeder
 */
class BasicEducationCurriculaSeeder extends Seeder
{
    /** @var array<string, string> department => curriculum year */
    private const YEARS = [
        'preschool' => '2006-2007',
        'elementary' => '2012-2013',
        'junior_high' => '2012-2013',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach ($this->curricula() as $department => $levels) {
                $department = Department::from($department);
                $year = self::YEARS[$department->value];
                $suggested = Curriculum::suggestCodeAndName($department, null, $year, ClassSchedule::Regular);
                $curriculum = Curriculum::query()->updateOrCreate(
                    ['code' => $suggested['code']],
                    [
                        'department' => $department, 'program_id' => null, 'class_schedule' => ClassSchedule::Regular,
                        'name' => $suggested['name'], 'effective_school_year' => $year, 'is_active' => true,
                        'notes' => 'From the school\'s curriculum lists per grade level.',
                    ],
                );

                foreach ($levels as $levelCode => $rows) {
                    $level = GradeLevel::query()->where('code', $levelCode)->firstOrFail();
                    foreach ($rows as $order => [$code, $name, $units, $hours]) {
                        $subject = Subject::query()->updateOrCreate(
                            ['code' => $code],
                            ['name' => $name, 'department' => $department, 'units' => $units, 'lec_hours' => $hours, 'lab_hours' => 0, 'is_active' => true],
                        );
                        $curriculum->subjects()->updateOrCreate(
                            ['grade_level_id' => $level->id, 'subject_id' => $subject->id],
                            ['term_type' => TermType::FullYear, 'sort_order' => $order + 1],
                        );
                    }
                }
            }
        });
    }

    /** @return array<string, array<string, array<int, array{0: string, 1: string, 2: float, 3: float}>>> department => grade level code => [code, name, units, hours per week] */
    private function curricula(): array
    {
        return [
            Department::Preschool->value => [
                'PN' => [ // CY 2006-2007
                    ['PSPN ENGLISH', 'ENGLISH', 1.0, 0.0],
                    ['PSPN MATHEMATICS', 'MATHEMATICS', 1.0, 0.0],
                    ['PSPN READING', 'READING', 1.0, 0.0],
                ],
                'NUR' => [ // CY 2006-2007
                    ['PSN ENGLISH', 'ENGLISH', 1.0, 0.0],
                    ['PSN MATHEMATICS', 'MATHEMATICS', 1.0, 0.0],
                    ['PSN READING', 'READING', 1.0, 0.0],
                ],
                'K' => [ // CY 2006-2007
                    ['PSK ENGLISH', 'ENGLISH', 1.0, 2.0],
                    ['PSK FILIPINO', 'FILIPINO', 1.0, 1.5],
                    ['PSK MATHEMATICS', 'MATHEMATICS', 1.0, 2.5],
                    ['PSK READING', 'READING', 1.0, 4.0],
                    ['PSK COMP', 'COMPUTER', 1.0, 1.0],
                ],
            ],
            Department::Elementary->value => [
                'G1' => [ // CY 2012-2013
                    ['GSG1 LANG', 'LANGUAGE AND SPELLING', 1.0, 3.0],
                    ['GSG1 RDG', 'READING AND PHONICS', 1.0, 3.0],
                    ['GSG1 MATH', 'MATHEMATICS', 1.0, 5.0],
                    ['GSG1 MT', 'MOTHER TONGUE', 1.0, 4.0],
                    ['GSG1 FIL', 'FILIPINO', 1.0, 4.0],
                    ['GSG1 ARAL PAN', 'ARALING PANLIPUNAN', 1.0, 2.0],
                    ['GSG1 ART', 'MAPEH-ART EDUCATION', 1.0, 1.0],
                    ['GSG1 HEALTH', 'MAPEH-HEALTH EDUCATION', 1.0, 1.0],
                    ['GSG1 MUSIC', 'MAPEH-MUSIC EDUCATION', 1.0, 1.0],
                    ['GSG1 PE', 'MAPEH-PHYSICAL EDUCATION', 1.0, 1.0],
                    ['GSG1 ESP', 'EDUKASYON SA PAGPAPAKATAO', 1.0, 2.0],
                    ['GSG1 SLE', 'SPIRITUAL LIVING EDUCATION', 1.0, 1.0],
                    ['GSG1 WRI', 'WRITING', 1.0, 1.0],
                    ['GSG1 SCTG', 'SCOUTING', 1.0, 1.0],
                    ['GSG1 COMP', 'COMPUTER EDUCATION', 1.0, 1.0],
                ],
                'G2' => [ // CY 2012-2013
                    ['GSG2 LANG', 'LANGUAGE AND SPELLING', 1.0, 3.0],
                    ['GSG2 RDG', 'READING AND PHONICS', 1.0, 4.0],
                    ['GSG2 MATH', 'MATHEMATICS', 1.0, 5.0],
                    ['GSG2 MT', 'MOTHER TONGUE', 1.0, 4.0],
                    ['GSG2 FIL', 'FILIPINO', 1.0, 4.0],
                    ['GSG2 ARAL PAN', 'ARALING PANLIPUNAN', 1.0, 2.0],
                    ['GSG2 ART', 'MAPE-ART EDUCATION', 1.0, 3.0],
                    ['GSG2 HEALTH', 'MAPEH-HEALTH EDUCATION', 1.0, 1.0],
                    ['GSG2 MUSIC', 'MAPEH-MUSIC EDUCATION', 1.0, 1.0],
                    ['GSG2 PE', 'MAPE-PHYSICAL EDUCATION', 1.0, 1.0],
                    ['GSG2 COMP', 'COMPUTER EDUCATION', 1.0, 1.0],
                    ['GSG2 ESP', 'EDUKASYON SA PAGPAPAKATAO', 1.0, 2.0],
                    ['GSG2 SLE', 'SPIRITUAL LIVING EDUCATION', 1.0, 1.0],
                    ['GSG2 WRI', 'WRITING', 1.0, 1.0],
                    ['GSG2 SCTG', 'SCOUTING', 1.0, 1.0],
                ],
                'G3' => [ // CY 2012-2013
                    ['GSG3 LANG', 'LANGUAGE AND SPELLING', 1.0, 3.0],
                    ['GSG3 RDG', 'READING AND PHONICS', 1.0, 4.0],
                    ['GSG3 MATH', 'MATHEMATICS', 1.0, 5.0],
                    ['GSG3 MT', 'MOTHER TONGUE', 1.0, 4.0],
                    ['GSG3 SCI', 'SCIENCE AND HEALTH', 1.0, 4.0],
                    ['GSG3 FIL', 'FILIPINO', 1.0, 4.0],
                    ['GSG3 ARAL PAN', 'ARALING PANLIPUNAN', 1.0, 2.0],
                    ['GSG3 ART', 'MAPE-ART EDUCATION', 1.0, 0.0],
                    ['GSG3 HEALTH', 'MAPE-HEALTH EDUCATION', 1.0, 1.0],
                    ['GSG3 MUSIC', 'MAPE-MUSIC EDUCATION', 1.0, 1.0],
                    ['GSG3 PE', 'MAPE-PHYSICAL EDUCATION', 1.0, 1.0],
                    ['GSG3 COMP', 'COMPUTER EDUCATION', 1.0, 1.0],
                    ['GSG3 CHAR ED', 'CHARACTER EDUCATION', 1.0, 2.0],
                    ['GSG3 SLE', 'SPIRITUAL LIVING EDUCATION', 1.0, 1.0],
                    ['GSG3 SCTG', 'SCOUTING', 1.0, 1.0],
                ],
                'G4' => [ // CY 2006-2007
                    ['GSG4 LANG', 'LANGUAGE AND SPELLING', 1.0, 3.0],
                    ['GSG4 RDG', 'READING AND PHONICS', 1.0, 4.0],
                    ['GSG4 MATH', 'MATHEMATICS', 1.0, 5.0],
                    ['GSG4 SCI', 'SCIENCE AND HEALTH', 1.0, 4.0],
                    ['GSG4 FIL', 'FILIPINO', 1.0, 4.0],
                    ['GSG4 ARAL PAN', 'ARALING PANLIPUNAN', 1.0, 2.0],
                    ['GSG4 MAPE', 'MAPE (Music, Arts & Physical Education)', 1.0, 3.0],
                    ['GSG4 COMP', 'COMPUTER EDUCATION', 1.0, 1.0],
                    ['GSG4 HELE', 'HOME ECONOMICS & LIVELIHOOD EDUCATION', 1.0, 1.0],
                    ['GSG4 CHAR ED', 'CHARACTER EDUCATION', 1.0, 2.0],
                    ['GSG4 SLE', 'SPIRITUAL LIVING EDUCATION', 1.0, 1.0],
                    ['GSG4 SCTG', 'SCOUTING', 1.0, 1.0],
                ],
                'G5' => [ // CY 2006-2007
                    ['GSG5 LANG', 'LANGUAGE AND SPELLING', 1.0, 3.0],
                    ['GSG5 RDG', 'READING AND PHONICS', 1.0, 4.0],
                    ['GSG5 MATH', 'MATHEMATICS', 1.0, 5.0],
                    ['GSG5 SCI', 'SCIENCE AND HEALTH', 1.0, 4.0],
                    ['GSG5 FIL', 'FILIPINO', 1.0, 4.0],
                    ['GSG5 ARAL PAN', 'ARALING PANLIPUNAN', 1.0, 2.0],
                    ['GSG5 MAPE', 'MAPE (Music, Arts & Physical Education)', 1.0, 3.0],
                    ['GSG5 COMP', 'COMPUTER EDUCATION', 1.0, 1.0],
                    ['GSG5 HELE', 'HOME ECONOMICS & LIVELIHOOD EDUCATION', 1.0, 1.0],
                    ['GSG5 CHAR ED', 'CHARACTER EDUCATION', 1.0, 2.0],
                    ['GSG5 SLE', 'SPIRITUAL LIVING EDUCATION', 1.0, 1.0],
                    ['GSG5 SCTG', 'SCOUTING', 1.0, 1.0],
                ],
                'G6' => [ // CY 2006-2007
                    ['GSG6 LANG', 'LANGUAGE AND SPELLING', 1.0, 3.0],
                    ['GSG6 RDG', 'READING AND PHONICS', 1.0, 4.0],
                    ['GSG6 MATH', 'MATHEMATICS', 1.0, 5.0],
                    ['GSG6 SCI', 'SCIENCE AND HEALTH', 1.0, 4.0],
                    ['GSG6 FIL', 'FILIPINO', 1.0, 4.0],
                    ['GSG6 ARAL PAN', 'ARALING PANLIPUNAN', 1.0, 2.0],
                    ['GSG6 MAPE', 'MAPE (Music, Arts & Physical Education)', 1.0, 3.0],
                    ['GSG6 COMP', 'COMPUTER EDUCATION', 1.0, 1.0],
                    ['GSG6 HELE', 'HOME ECONOMICS & LIVELIHOOD EDUCATION', 1.0, 1.0],
                    ['GSG6 CHAR ED', 'CHARACTER EDUCATION', 1.0, 2.0],
                    ['GSG6 SLE', 'SPIRITUAL LIVING EDUCATION', 1.0, 1.0],
                    ['GSG6 SCTG', 'SCOUTING', 1.0, 1.0],
                ],
            ],
            Department::JuniorHigh->value => [
                'G7' => [ // CY 2012-2013
                    ['HSYR1 FIL', 'FILIPINO1', 1.0, 4.0],
                    ['HSYR1 ENG', 'ENGLISH1', 1.0, 5.0],
                    ['HSYR1 ES', 'ELECTIVE', 1.0, 3.0],
                    ['HSYR1 MATH', 'MATHEMATICS1', 1.0, 5.0],
                    ['HSYR1 SCI', 'SCIENCE AND TECHNOLOGY', 1.0, 5.0],
                    ['HSYR1 AP', 'ARALING PANLIPUNAN', 1.0, 3.0],
                    ['HSYR1 COMP', 'TLE - TECHNOLOGY', 1.0, 0.0],
                    ['HSYR1 HE', 'TLE - LIVELIHOOD EDUCATION', 1.0, 0.0],
                    ['HSYR1 ART', 'MAPEH-ART EDUCATION', 1.0, 1.0],
                    ['HSYR1 HEALTH', 'MAPEH-HEALTH EDUCATION', 1.0, 1.0],
                    ['HSYR1 MUSIC', 'MAPEH-MUSIC EDUCATION', 1.0, 1.0],
                    ['HSYR1 PE', 'MAPEH-PHYSICAL EDUCATION', 1.0, 1.0],
                    ['HSYR1 EDP', 'EDUKASYON SA PAGPAPAKATAO (EsP)', 1.0, 2.0],
                    ['HSYR1 DEV RDG', 'DEVELOPMENTAL READING', 1.0, 1.0],
                ],
                'G8' => [ // CY 2012-2013
                    ['HSYR2 FIL', 'FILIPINO', 1.2, 3.0],
                    ['HSYR2 ENG', 'ENGLISH', 1.5, 5.0],
                    ['HSYR2 MATH', 'MATHEMATICS', 1.5, 5.0],
                    ['HSYR2 SCI', 'SCIENCE AND TECHNOLOGY', 1.8, 6.0],
                    ['HSYR2 AP', 'ARALING PANLIPUNAN- ASIAN HISTORY', 1.2, 3.0],
                    ['HSYR2 COMP', 'TLE -COMPUTER EDUCATION', 0.6, 0.0],
                    ['HSYR2 HE', 'TLE -HOME ECONOMICS', 0.6, 2.0],
                    ['HSYR2 ART', 'MAPEH-ART EDUCATION', 0.3, 1.0],
                    ['HSYR2 HEALTH', 'MAPEH-HEALTH EDUCATION', 0.0, 0.0],
                    ['HSYR2 MUSIC', 'MAPEH-MUSIC EDUCATION', 0.3, 1.0],
                    ['HSYR2 PE', 'MAPEH-PHYSICAL EDUCATION', 0.3, 1.0],
                    ['HSYR2 EDP', 'EDUKASYON SA PAGPAPAHALAGA', 0.6, 1.0],
                    ['HSYR2 EL', 'ELECTIVE', 1.0, 3.0],
                    ['HSYR2 HR', 'HOMEROOM2', 0.0, 1.0],
                    ['HSYR2 INTRO TO RES', 'INTRO TO RESEARCH', 0.0, 0.0],
                    ['HSYR2 DEV RDG', 'DEVELOPMENTAL READING', 0.0, 0.0],
                ],
                'G9' => [ // CY 2012-2013
                    ['HSYR3 ACCTG', 'ACCOUNTING 101', 1.2, 0.0],
                    ['HSYR3 AP', 'ARALING PANLIPUNAN', 0.0, 3.0],
                    ['HSYR3 ART', 'MAPEH-ART EDUCATION', 0.6, 0.0],
                    ['HSYR3 BIOTECH', 'BIOTECHNOLOGY', 0.9, 0.0],
                    ['HSYR3 BSC PHY', 'BASIC PHYSICS', 1.0, 0.0],
                    ['HSYR3 BUS. ENG', 'BUSINESS ENGLISH', 1.5, 0.0],
                    ['HSYR3 COMP', 'TLE - COMPUTER EDUCATION', 1.2, 2.0],
                    ['HSYR3 EDP', 'EDUKASYON SA PAGPAPAHALAGA', 1.5, 1.0],
                    ['HSYR3 EL', 'ELECTIVE', 0.0, 3.0],
                    ['HSYR3 ENG', 'ENGLISH', 1.8, 5.0],
                    ['HSYR3 ENTREP', 'ENTREPRENEURSHIP 1', 0.0, 0.0],
                    ['HSYR3 FIL', 'FILIPINO', 0.0, 3.0],
                    ['HSYR3 HEALTH', 'MAPEH-HEALTH EDUCATION', 0.0, 0.0],
                    ['HSYR3 JRNLSM', 'JOURNALISM', 0.0, 0.0],
                    ['HSYR3 MATH', 'MATHEMATICS', 0.0, 5.0],
                    ['HSYR3 MKTG', 'MARKETING 1', 0.0, 0.0],
                    ['HSYR3 MUSIC', 'MAPEH-MUSIC EDUCATION', 0.0, 0.0],
                    ['HSYR3 PE', 'MAPEH-PHYSICAL EDUCATION', 0.0, 0.0],
                    ['HSYR3 PRAC ELEC', 'PRACTICAL ELECTRICITY', 0.0, 0.0],
                    ['HSYR3 SCI', 'SCIENCE AND TECHNOLOGY', 0.0, 6.0],
                    ['HSYR3 THEATRE', 'THEATRE', 0.0, 0.0],
                ],
                'G10' => [ // CY 2006-2007
                    ['HSYR4 FIL', 'FILIPINO', 1.2, 4.0],
                    ['HSYR4 ENG', 'ENGLISH', 1.5, 5.0],
                    ['HSYR4 MATH', 'MATHEMATICS', 1.5, 5.0],
                    ['HSYR4 SCI', 'SCIENCE AND TECHNOLOGY', 1.8, 5.0],
                    ['HSYR4 AP', 'ARALING PANLIPUNAN', 1.2, 3.0],
                    ['HSYR4 COMP', 'TLE - COMPUTER EDUCATION', 0.6, 2.0],
                    ['HSYR4 HE', 'TLE - HOME ECONOMICS', 0.6, 0.0],
                    ['HSYR4 MAPEH', 'MAPEH', 1.2, 3.0],
                    ['HSYR4 EDP', 'EDUKASYON SA PAGPAPAKATAO', 0.9, 2.0],
                    ['HSYR4 EL', 'ELECTIVE', 1.0, 3.0],
                    ['HSYR4 CAT', 'CAT / SCOUTING', 0.3, 1.0],
                    ['HSYR4 HR', 'HOMEROOM', 0.0, 0.0],
                ],
            ],
        ];
    }
}
