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
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * BSIT (regular) miscellaneous fees and other charges 2026-2027, from the old system's
 * "List of miscellaneous fees / other charges for 2026-2027, Bachelor of Science in Information Technology".
 *
 * Makes these BSIT's own lists: BSIT's other miscellaneous fees / other charges of 2026-2027 are removed
 * (soft-deleted), matching ones are updated. Hands-on fees are tied to the subject category of the old list
 * ("Handson sub catg") and charged for each carried subject of that category (Subjects → Category, from the
 * college subject listing). Tuition is unchanged.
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

    /**
     * Hands-on fees: name => [amount, subject category], as in the old list's "Handson sub catg" column.
     * "Net Working 1" is the category "Networking 1" in the subject listing; "Advance Database Systems 2" and
     * "Research 2" have no subjects in the listing yet, so they apply once a subject gets that category.
     */
    public const HANDS_ON = [
        'Accounting Principles' => [314, 'Accounting Principles'],
        'Advance Computer' => [2050, 'Advance Computer'],
        'Advance Database Systems 1' => [2150, 'Advance Database Systems 1'],
        'Advance Database Systems 2' => [2150, 'Advance Database Systems 2'],
        'Application development & emerging technology' => [2150, 'Application Development and Emerging Technology'],
        'Art Appreciation' => [150, 'Art Appreciation'],
        'Capstone Project 1' => [2200, 'Capstone Project 1'],
        'Capstone Project 2' => [2200, 'Capstone Project 2'],
        'Computer programming 1' => [2150, 'Computer Programming 1'],
        'Computer programming 2' => [2150, 'Computer Programming 2'],
        'Contact Center' => [2150, 'Contact Center'],
        'Data structures and algorithms' => [2150, 'Data Structure and Algorithms'],
        'Database Management 2' => [3580, 'Database Management 2'],
        'Elective 1' => [2150, 'Elective 1'],
        'Elective 2' => [2150, 'Elective 2'],
        'Elective 3' => [2150, 'Elective 3: Web Development with Database Programming'],
        'Elective 4' => [2150, 'Elective 4:'],
        'Final Defense' => [2500, 'Capstone Project 2'],
        'Final Defense - Research 2' => [2500, 'Research 2'],
        'Final Defense Fee' => [2500, 'Capstone Project'],
        'Fitness Center Fee' => [400, 'PE 1'],
        'Fitness Center Fee 2' => [400, 'PE 2'],
        'Information Assurance Security 1' => [2150, 'Information Assurance Security 1'],
        'Information Assurance Security 2' => [2150, 'Information Assurance Security 2'],
        'Information Management 1' => [2150, 'Information Management 1'],
        'Institutional Management Enterprise' => [1000, 'Institutional Management Enterprise'],
        'Integrative Programming & Technologies 1' => [2150, 'Integrative Programming & Technologies 1'],
        'Introduction to Computer Education' => [2050, 'Introduction to Computer Education'],
        'Introduction to computing' => [2150, 'Introduction to Computing'],
        'Introduction to Human Computer Interaction' => [2150, 'Introduction to Human Computer Interaction'],
        'Net Working 1' => [2150, 'Networking 1'],
        'Networking 2' => [2150, 'Networking 2'],
        'Object Oriented Programming' => [2150, 'Object Oriented Programming'],
        'Operating Systems Applications' => [2150, 'Operating Systems Application'],
        'Practicum' => [850, 'Practicum'],
        'Proposal Defense Fee' => [2500, 'Systems Analysis and Design'],
        'Proposal Defense Fee: Capstone Project' => [2500, 'Capstone Project'],
        'Proposal Defense Fee: Capstone Project 1' => [2500, 'Capstone Project 1'],
        'Proposal Defense: Software Engineering' => [2500, 'Software Engineering'],
        'Purposive Communication fee' => [150, 'Purposive Communication'],
        'Systems Administration & maintenance' => [2150, 'Systems Administration and Maintenance'],
        'Systems Analysis and Design' => [2000, 'Systems Analysis and Design'],
        'Systems Integration & Architecture 1' => [2150, 'Systems Integration & Architecture 1'],
        'Technopreneurship' => [2150, 'Technopreneurship'],
        'Visual Graphics and Computer Animation' => [2150, 'Visual Graphics with Computer Animation'],
        'Web Systems & Technologies' => [2150, 'Web Systems & Technologies'],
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
            $none = ['term_type' => null, 'charge_to' => null, 'foreign_only' => false, 'yearly' => false, 'charged_once' => false, 'is_optional' => false, 'subject_category' => null];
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
            foreach (self::HANDS_ON as $name => [$amount, $category]) {
                $put(FeeCategory::OtherCharge, $name, $amount, FeeBasis::PerSubject, params: ['subject_category' => $category]);
            }

            // Anything else in BSIT's 2026-2027 miscellaneous / other charges lists is not on the old system's list.
            Fee::query()->where($base)->whereIn('category', [FeeCategory::Miscellaneous, FeeCategory::OtherCharge])
                ->whereNotIn('id', $kept)->get()->each->delete();
        });
    }
}
