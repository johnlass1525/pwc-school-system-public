<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;

/**
 * College fee table 2026-2027, taken from the old system's Certification of Registration of a
 * 1st-year BSIT (Evening Program) student, 1st Semester (E:\assessment.pdf, total 19,797.00).
 *
 * Assumptions (to confirm with the accounting office):
 * - Tuition 550.00 per unit and the BSIT fees (membership, PSITS, program fee) apply to BSIT,
 *   regular and evening; the other fees apply to all College students.
 * - "Fitness Center Fee 1" is charged on GEPE 001 (Movement Enhancement).
 * Safe to re-run: existing fees are left alone.
 */
class FeeTable20262027Seeder extends Seeder
{
    public const MISCELLANEOUS = [
        'Athletics Fee' => 197, 'Audio Visual' => 155, 'Automation Fee' => 210, 'Development Fee' => 104,
        'Development Flexible Learning Materials Fee' => 250, 'Energy Fee' => 440, 'Flexible Learning Fee' => 450,
        'General Fund Fee' => 100, 'Guidance Fee' => 106, 'Institutional Services Fee' => 150, 'Internet Fee' => 250,
        'Library Fee' => 405, 'Medico-Dental Fee' => 100, 'Publications Fee' => 58, 'Registration Fee' => 415,
    ];

    public const OTHER_CHARGES = [
        'Campus ministry' => 120, 'Community Extension Fee' => 102, 'Culture and Arts' => 29, 'DACS' => 75,
        'Guidance Testing Fee' => 203, 'I.D Fee' => 150, 'Institutional Exhibit Fee' => 100, 'Insurance Fee' => 120,
        'Intramurals Fee' => 276, 'Museum' => 50, 'Research Fee' => 187, 'Seminar Development Fee' => 1000,
        'Student Activity' => 105, 'Student Development' => 50, 'Student Organization Fee' => 100,
        'Student Supreme Council Fee (SSC) Fee' => 75, 'Testpapers' => 365,
    ];

    public const BSIT_CHARGES = [
        'BSIT membership fee' => 200, 'Philippine Society of Info. Tech Students' => 400, 'Program fee' => 650,
    ];

    /** subject code => [fee name, amount] */
    public const SUBJECT_FEES = [
        'ITCC 001' => ['Introduction to computing', 2150],
        'GECC 002' => ['Purposive Communication fee', 150],
        'GEPE 001' => ['Fitness Center Fee 1', 400],
    ];

    public function run(): void
    {
        $year = SchoolYear::query()->where('name', '2026-2027')->first();
        if (! $year) {
            $this->command?->warn('School year 2026-2027 not found; nothing loaded.');

            return;
        }

        $college = Department::College;
        $bsit = Program::query()->where('department', $college)->where('code', 'like', 'BSIT%')->pluck('id');
        $fee = function (array $match, array $values) use ($year) {
            Fee::query()->firstOrCreate(['school_year_id' => $year->id, ...$match], ['is_active' => true, ...$values]);
        };

        foreach ($bsit as $programId) {
            $fee(['category' => FeeCategory::Tuition, 'name' => 'Tuition', 'department' => $college, 'program_id' => $programId],
                ['basis' => FeeBasis::PerUnit, 'amount' => 550]);
            foreach (self::BSIT_CHARGES as $name => $amount) {
                $fee(['category' => FeeCategory::OtherCharge, 'name' => $name, 'department' => $college, 'program_id' => $programId],
                    ['basis' => FeeBasis::Fixed, 'amount' => $amount]);
            }
        }

        foreach (self::MISCELLANEOUS as $name => $amount) {
            $fee(['category' => FeeCategory::Miscellaneous, 'name' => $name, 'department' => $college], ['basis' => FeeBasis::Fixed, 'amount' => $amount]);
        }
        foreach (self::OTHER_CHARGES as $name => $amount) {
            $fee(['category' => FeeCategory::OtherCharge, 'name' => $name, 'department' => $college], ['basis' => FeeBasis::Fixed, 'amount' => $amount]);
        }
        foreach (self::SUBJECT_FEES as $code => [$name, $amount]) {
            if ($subjectId = Subject::query()->where('code', $code)->value('id')) {
                $fee(['category' => FeeCategory::OtherCharge, 'name' => $name, 'subject_id' => $subjectId, 'department' => $college],
                    ['basis' => FeeBasis::PerSubject, 'amount' => $amount]);
            }
        }

        PaymentScheme::query()->firstOrCreate(['school_year_id' => $year->id, 'name' => 'Installment'], [
            'tuition_discount_percent' => 0,
            'downpayment' => 2500,
            'installments' => [
                ['label' => 'Prelim', 'due_on' => null, 'percent' => 1],
                ['label' => 'Midterm', 'due_on' => null, 'percent' => 1],
                ['label' => 'Finals', 'due_on' => null, 'percent' => 1],
            ],
            'is_active' => true,
        ]);
    }
}
