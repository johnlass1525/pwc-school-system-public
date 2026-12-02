<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Database\Seeder;

/**
 * Other school fees 2026-2027 from the old system's list (E:\OTHER SCHOOL FEES.pdf, "LIST OF OTHER SCHOOL FEE FOR
 * 2026 - 2027"), kept in database/data/other-school-fees-2026-2027.csv: 412 fees with the "ALL" amount (no fee
 * has a per-year amount). Loaded as Other school fees for all students, paid at the cashier when needed
 * (Payment > Other School Fees), never assessed. ₱1.00 and ₱0.00 are the old list's "amount typed at payment".
 * Safe to re-run: updates the amount of a fee with the same name.
 */
class OtherSchoolFees20262027Seeder extends Seeder
{
    public const FILE = 'data/other-school-fees-2026-2027.csv';

    /** @return array<int, array{name: string, amount: string}> */
    public static function rows(): array
    {
        $handle = fopen(database_path(self::FILE), 'r');
        $header = fgetcsv($handle, escape: '\\');
        $rows = [];
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $rows[] = array_combine($header, $line);
        }
        fclose($handle);

        return $rows;
    }

    public function run(): void
    {
        $year = SchoolYear::query()->where('name', '2026-2027')->first();
        if (! $year) {
            $this->command?->warn('School year 2026-2027 not found; other school fees skipped.');

            return;
        }

        $added = 0;
        foreach (self::rows() as $row) {
            $fee = Fee::query()->updateOrCreate(
                [
                    'school_year_id' => $year->id, 'category' => FeeCategory::OtherSchoolFee, 'name' => trim($row['name']),
                    'department' => null, 'program_id' => null, 'grade_level_id' => null, 'subject_id' => null,
                ],
                ['basis' => FeeBasis::Fixed, 'amount' => $row['amount'], 'pay_at_cashier' => true, 'is_active' => true],
            );
            $added += $fee->wasRecentlyCreated ? 1 : 0;
        }

        $this->command?->info(sprintf('Other school fees 2026-2027: %d loaded (%d new).', count(self::rows()), $added));
    }
}
