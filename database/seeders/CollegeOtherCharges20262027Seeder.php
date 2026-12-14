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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * College other charges 2026-2027 from the old system's "List of other charges for 2026 - 2027", one list per course
 * (E:\OTHER CHARGES.pdf, 213 pages, loaded 2026-12-11), in database/data/other-charges-college-2026-2027.csv.
 *
 * - The pages without a course are the "All courses" College list (13 fees, 4,763.00).
 * - Each course in the system whose name (and major) matches a list gets it as its own other charges; a course
 *   without one takes its majors' list (BSEd), as the miscellaneous fees (CollegeMiscFees20262027Seeder::listFor()).
 * - Hands-on fees ("HANDSON SUB CATG") are charged per carried subject of that subject category; a category spelled
 *   differently only by punctuation takes the subjects' spelling ("Net Working 1" -> "Networking 1").
 * - The old list's ticks: Yearly, Foreign only, New only, Old only, Charged once; SEM "1ST" = 1st semester only;
 *   YEAR LEVEL = that year level only. Rows the old printout cut at a page break (no type / sem) are per type, all sems.
 * - A course's (or the default list's) other other charges are removed (soft deleted) so its list is the printed one.
 * Safe to re-run. Saved assessments change only when the enrollment is re-assessed.
 */
class CollegeOtherCharges20262027Seeder extends Seeder
{
    public const FILE = 'data/other-charges-college-2026-2027.csv';

    /** @var array<int, string> "BSIT: 51 fees" for each course that got its own list */
    public array $loaded = [];

    /** @var array<int, string> lists whose course is not in the system */
    public array $skipped = [];

    /** @return Collection<string, Collection<int, array<string, string>>> "name|major" key => rows; "All courses" under "" */
    public static function lists(): Collection
    {
        $handle = fopen(database_path(self::FILE), 'r');
        $header = fgetcsv($handle, escape: '\\');
        $rows = collect();
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $rows->push(array_combine($header, $line));
        }
        fclose($handle);

        return $rows->groupBy(fn (array $r) => $r['course'] === '' ? '' : CollegeMiscFees20262027Seeder::key($r['course']).'|'.CollegeMiscFees20262027Seeder::key($r['major']));
    }

    public function run(): void
    {
        $year = SchoolYear::query()->where('name', '2026-2027')->first();
        if (! $year) {
            $this->command?->warn('School year 2026-2027 not found; nothing loaded.');

            return;
        }
        $this->loadCollege($year);
        $this->command?->info('College other charges loaded: '.implode('; ', $this->loaded));
        if ($this->skipped) {
            $this->command?->warn('Lists of courses not in the system: '.implode('; ', $this->skipped));
        }
    }

    public function loadCollege(SchoolYear $year): void
    {
        $lists = self::lists();
        $levels = GradeLevel::query()->where('department', Department::College)->pluck('id', 'code');

        DB::transaction(function () use ($year, $lists, $levels) {
            $this->apply($year, null, $lists->get(''), $levels);

            $used = [''];
            foreach (Program::query()->where('department', Department::College)->orderBy('code')->get() as $program) {
                $rows = CollegeMiscFees20262027Seeder::listFor($program, $lists);
                if (! $rows) {
                    continue;
                }
                $used[] = $lists->search($rows, true);
                $this->apply($year, $program, $rows, $levels);
                $this->loaded[] = "{$program->code}: {$rows->count()} fees";
            }

            $this->skipped = $lists->except($used)->map(fn ($rows) => trim($rows->first()['course'].($rows->first()['major'] !== '' ? ':::'.$rows->first()['major'] : '')))->values()->all();
        });
    }

    /**
     * Make the course's (or, with no course, the "All courses" College) other charges the given rows.
     *
     * @param  Collection<int, array<string, string>>  $rows
     * @param  Collection<string, int>  $levels
     */
    private function apply(SchoolYear $year, ?Program $program, Collection $rows, Collection $levels): void
    {
        $list = fn () => Fee::query()->where('school_year_id', $year->id)->where('category', FeeCategory::OtherCharge)
            ->when($program, fn ($q) => $q->where('program_id', $program->id), fn ($q) => $q->whereNull('program_id')->where('department', Department::College));

        $kept = [];
        foreach ($rows as $row) {
            $levelId = $row['year'] !== '' ? ($levels["COL{$row['year']}"] ?? null) : null;
            if ($row['year'] !== '' && ! $levelId) {
                continue;
            }
            $termType = $row['sem'] !== '' ? TermType::from($row['sem']) : null;
            $chargeTo = match (true) {
                (bool) $row['new'] => FeeChargeTo::New,
                (bool) $row['old'] => FeeChargeTo::Old,
                default => null,
            };
            $category = $row['category'] !== '' ? $row['category'] : null;
            $fee = $list()->where('name', $row['fee'])->where('grade_level_id', $levelId)->where('term_type', $termType)
                ->where('charge_to', $chargeTo)->where('subject_category', $category)->whereNull('subject_id')
                ->whereNotIn('id', $kept)->first()
                ?? new Fee(['school_year_id' => $year->id, 'category' => FeeCategory::OtherCharge, 'name' => $row['fee'],
                    'department' => Department::College, 'program_id' => $program?->id, 'grade_level_id' => $levelId,
                    'term_type' => $termType, 'charge_to' => $chargeTo, 'subject_category' => $category]);
            $fee->fill([
                'basis' => FeeBasis::from($row['basis']), 'amount' => $row['amount'], 'is_active' => true,
                'yearly' => (bool) $row['yearly'], 'charged_once' => (bool) $row['once'], 'foreign_only' => (bool) $row['foreign'],
                'is_optional' => false, 'counts_as_tuition' => false,
            ])->save();
            $kept[] = $fee->id;
        }

        $list()->whereNotIn('id', $kept)->get()->each->delete();
    }
}
