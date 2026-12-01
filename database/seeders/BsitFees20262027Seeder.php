<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * BSIT (regular) miscellaneous fees and other charges 2026-2027, from the old system's
 * "List of miscellaneous fees / other charges for 2026-2027, Bachelor of Science in Information Technology".
 *
 * Makes these BSIT's own lists: BSIT's other miscellaneous fees / other charges of 2026-2027 are removed
 * (soft-deleted), matching ones are updated. Hands-on fees are linked to the subject named in the old list;
 * those whose subject is not in the subject list yet are skipped (see SKIPPED_HANDS_ON). Tuition is unchanged.
 * Safe to re-run.
 */
class BsitFees20262027Seeder extends Seeder
{
    /** Total 5,877.00 */
    public const MISCELLANEOUS = [
        'Athletics Fee' => 325, 'Audio Visual Fee' => 390, 'Automation Fee' => 300, 'Development Fee' => 550,
        'Development Flexible Learning Materials Fee' => 250, 'Energy Fee' => 695, 'Flexible Learning Fee' => 450,
        'General Fund Fee' => 250, 'Guidance Fee' => 227, 'Institutional Services Fee' => 400, 'Internet Fee' => 500,
        'Library Fee' => 695, 'Medico-Dental Fee' => 285, 'Publications Fee' => 145, 'Registration Fee' => 415,
    ];

    /** name => [amount, parameters]; all year, all semesters unless set. */
    public const OTHER_CHARGES = [
        'BSIT membership fee (new)' => [200, ['yearly' => true]],
        'Campus ministry' => [120, ['yearly' => true]],
        'Community Extension Fee' => [250, []],
        'Culture and Arts' => [77, []],
        'DACS' => [100, []],
        'Foreign Students Fee' => [1100, ['foreign_only' => true, 'yearly' => true]],
        'Guidance Testing Fee' => [223, []],
        'I.D Fee' => [150, ['charge_to' => FeeChargeTo::New]],
        'Institutional Exhibit Fee' => [100, ['yearly' => true]],
        'Insurance Fee' => [120, ['yearly' => true]],
        'Intramurals Fee' => [276, ['yearly' => true]],
        'Museum' => [100, []],
        'Philippine Society of Info. Tech Students' => [400, ['yearly' => true]],
        'Program fee' => [650, ['yearly' => true]],
        'Research Fee' => [367, []],
        'Seminar Development Fee' => [1000, ['yearly' => true]],
        'Student Activity' => [157, []],
        'Student Development' => [100, []],
        'Student Organization Fee' => [100, ['yearly' => true]],
        'Student Supreme Council Fee (SSC) Fee' => [75, ['term_type' => TermType::FirstSemester]],
        'Testpapers' => [365, []],
    ];

    /** Year-level fees: grade level code => [name => [amount, parameters]] */
    public const YEAR_LEVEL_CHARGES = [
        'COL4' => [
            'Alumni Fee' => [100, ['term_type' => TermType::FirstSemester, 'yearly' => true]],
            'Graduation Fee' => [1500, ['term_type' => TermType::FirstSemester, 'yearly' => true]],
        ],
        'COL5' => [
            'Retreat fee' => [3000, ['yearly' => true]],
        ],
    ];

    /** Hands-on fees: name => [amount, subject code]. The old list's hands-on subject is in the comment. */
    public const HANDS_ON = [
        'Accounting Principles' => [314, 'ITDC 003'],
        'Application development & emerging technology' => [2150, 'ITCC 006'],
        'Art Appreciation' => [150, 'GECC 006'],
        'Capstone Project 1' => [2200, 'ITPC 019'],
        'Capstone Project 2' => [2200, 'ITPC 020'],
        'Computer programming 1' => [2150, 'ITCC 002'],
        'Computer programming 2' => [2150, 'ITCC 003'],
        'Data structures and algorithms' => [2150, 'ITCC 004'],
        'Elective 1' => [2150, 'ITEC 005'],
        'Elective 2' => [2150, 'ITEC 006'],
        'Elective 3' => [2150, 'ITEC 007'], // (Elective 3: Web Development with Database Programming)
        'Elective 4' => [2150, 'ITEC 008'],
        'Final Defense' => [2500, 'ITPC 020'], // (Capstone Project 2)
        'Fitness Center Fee' => [400, 'GEPE 001'], // (PE 1)
        'Fitness Center Fee 2' => [400, 'GEPE 002'], // (PE 2)
        'Information Assurance Security 1' => [2150, 'ITPC 007'],
        'Information Assurance Security 2' => [2150, 'ITPC 008'],
        'Information Management 1' => [2150, 'ITCC 005'],
        'Institutional Management Enterprise' => [1000, 'PWC 004'],
        'Integrative Programming & Technologies 1' => [2150, 'ITPC 003'],
        'Introduction to computing' => [2150, 'ITCC 001'],
        'Introduction to Human Computer Interaction' => [2150, 'ITPC 021'], // (Human Computer Interaction 1)
        'Net Working 1' => [2150, 'ITPC 001'],
        'Networking 2' => [2150, 'ITPC 006'],
        'Object Oriented Programming' => [2150, 'ITDC 002'],
        'Operating Systems Applications' => [2150, 'ITDC 005'],
        'Practicum' => [850, 'ITPC 014'],
        'Proposal Defense Fee: Capstone Project 1' => [2500, 'ITPC 019'],
        'Purposive Communication fee' => [150, 'GECC 002'],
        'Systems Administration & maintenance' => [2150, 'ITPC 017'],
        'Systems Integration & Architecture 1' => [2150, 'ITPC 005'],
        'Technopreneurship' => [2150, 'PWCIT 002'],
        'Web Systems & Technologies' => [2150, 'ITDC 001'],
    ];

    /** In the old list but no matching subject yet: name => [amount, old hands-on subject]. Not loaded. */
    public const SKIPPED_HANDS_ON = [
        'Advance Computer' => [2050, 'Advance Computer'],
        'Advance Database Systems 1' => [2150, 'Advance Database Systems 1'],
        'Advance Database Systems 2' => [2150, 'Advance Database Systems 2'],
        'Contact Center' => [2150, 'Contact Center'],
        'Database Management 2' => [3580, 'Database Management 2'],
        'Final Defense - Research 2' => [2500, 'Research 2'],
        'Final Defense Fee' => [2500, 'Capstone Project'],
        'Introduction to Computer Education' => [2050, 'Introduction to Computer Education'],
        'Proposal Defense Fee' => [2500, 'Systems Analysis and Design'],
        'Proposal Defense Fee: Capstone Project' => [2500, 'Capstone Project'],
        'Proposal Defense: Software Engineering' => [2500, 'Software Engineering'],
        'Systems Analysis and Design' => [2000, 'Systems Analysis and Design'],
        'Visual Graphics and Computer Animation' => [2150, 'Visual Graphics with Computer Animation'],
    ];

    public function run(): void
    {
        $year = SchoolYear::query()->where('name', '2026-2027')->first();
        $bsit = Program::query()->where('department', Department::College)->where('code', 'BSIT')->first();
        if (! $year || ! $bsit) {
            $this->command?->warn('School year 2026-2027 or program BSIT not found; nothing loaded.');

            return;
        }

        DB::transaction(function () use ($year, $bsit) {
            $base = ['school_year_id' => $year->id, 'program_id' => $bsit->id, 'department' => Department::College];
            $none = ['term_type' => null, 'charge_to' => null, 'foreign_only' => false, 'yearly' => false, 'charged_once' => false, 'is_optional' => false];
            $kept = [];
            $put = function (FeeCategory $category, string $name, float $amount, FeeBasis $basis, ?int $subjectId = null, ?int $levelId = null, array $params = []) use ($base, $none, &$kept) {
                $fee = Fee::query()->updateOrCreate(
                    [...$base, 'category' => $category, 'name' => $name, 'subject_id' => $subjectId, 'grade_level_id' => $levelId],
                    [...$none, ...$params, 'basis' => $basis, 'amount' => $amount, 'is_active' => true],
                );
                $kept[] = $fee->id;
            };

            foreach (self::MISCELLANEOUS as $name => $amount) {
                $put(FeeCategory::Miscellaneous, $name, $amount, FeeBasis::Fixed);
            }
            foreach (self::OTHER_CHARGES as $name => [$amount, $params]) {
                $put(FeeCategory::OtherCharge, $name, $amount, FeeBasis::Fixed, params: $params);
            }
            foreach (self::YEAR_LEVEL_CHARGES as $code => $fees) {
                $levelId = GradeLevel::query()->where('code', $code)->value('id');
                foreach ($levelId ? $fees : [] as $name => [$amount, $params]) {
                    $put(FeeCategory::OtherCharge, $name, $amount, FeeBasis::Fixed, levelId: $levelId, params: $params);
                }
            }
            foreach (self::HANDS_ON as $name => [$amount, $code]) {
                if ($subjectId = Subject::query()->where('code', $code)->value('id')) {
                    $put(FeeCategory::OtherCharge, $name, $amount, FeeBasis::PerSubject, $subjectId);
                } else {
                    $this->command?->warn("Subject {$code} not found; {$name} skipped.");
                }
            }

            // Anything else in BSIT's 2026-2027 miscellaneous / other charges lists is not on the old system's list.
            Fee::query()->where($base)->whereIn('category', [FeeCategory::Miscellaneous, FeeCategory::OtherCharge])
                ->whereNotIn('id', $kept)->get()->each->delete();
        });
    }
}
