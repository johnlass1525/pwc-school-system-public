<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Basic ed miscellaneous fees 2026-2027 from the old system's list (E:\MISC FOR BED.pdf), kept in
 * database/data/misc-bed-2026-2027.csv: Pre-Nursery to Grade 10, and Senior High Grade 11 "Academics" /
 * "Tech Pro" (the same list) with its "(Public)" list. Other Grade 11 / 12 lists, Sunday High and Ciudades are
 * not used (as decided by the school, 2026-12-01).
 *
 * Loaded as the "All courses" list per grade level, charged once a school year; Senior High: the list of each
 * active strand (Academics, Tech Pro), and
 * the regular list only to students not from a public school, the "(Public)" list only to public school students.
 * SUM = summer term only. This replaces the earlier basic ed miscellaneous fees of these grade levels. Safe to re-run.
 */
class BedMiscFees20262027Seeder extends Seeder
{
    public const FILE = 'data/misc-bed-2026-2027.csv';

    /** @return array<int, array<string, string>> */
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
            $this->command?->warn('School year 2026-2027 not found; nothing loaded.');

            return;
        }
        $levels = GradeLevel::query()->get()->keyBy('code');

        DB::transaction(function () use ($year, $levels) {
            $kept = [];
            $levelIds = [];
            foreach (self::rows() as $row) {
                $level = $levels[$row['grade_level']] ?? null;
                if (! $level) {
                    $this->command?->warn("Grade level {$row['grade_level']} not found; {$row['name']} skipped.");

                    continue;
                }
                $levelIds[$level->id] = true;
                // Senior High: the list of each strand (Academics, Tech Pro); other levels: all students.
                $programs = $level->department === Department::SeniorHigh ? TuitionFees20262027Seeder::seniorHighStrands() : [null];
                foreach ($programs as $programId) {
                    $fee = Fee::query()->updateOrCreate([
                        'school_year_id' => $year->id,
                        'category' => FeeCategory::Miscellaneous,
                        'name' => $row['name'],
                        'program_id' => $programId,
                        'grade_level_id' => $level->id,
                        'charge_to' => FeeChargeTo::tryFrom($row['charge_to']),
                        'term_type' => $row['sem'] === 'SUM' ? TermType::Summer : null,
                    ], [
                        'department' => $level->department,
                        'basis' => FeeBasis::Fixed,
                        'amount' => (float) $row['amount'],
                        'foreign_only' => $row['foreign_only'] === '1',
                        'yearly' => true,
                        'is_active' => true,
                        'subject_id' => null,
                        'subject_category' => null,
                    ]);
                    $kept[] = $fee->id;
                }
            }

            // Miscellaneous fees of these grade levels that are not on the list (e.g. earlier "All courses" Senior High rows).
            Fee::query()->where('school_year_id', $year->id)->where('category', FeeCategory::Miscellaneous)
                ->whereIn('grade_level_id', array_keys($levelIds))
                ->whereNotIn('id', $kept)->get()->each->delete();
        });
    }
}
