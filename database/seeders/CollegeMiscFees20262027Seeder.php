<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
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
 * College miscellaneous fees 2026-2027 from the old system's "List of miscellaneous fees for 2026 - 2027", one page per
 * course (E:\MISC FOR TED.pdf, 120 pages, loaded 2026-12-11), in database/data/misc-college-2026-2027.csv.
 *
 * - The pages without a course are the "All courses" College list (22 fees, 5,635.00).
 * - Each course in the system whose name (and major) matches a page gets that page as its own list: regular courses
 *   15 fees 5,877.00, evening / weekend courses 15 fees 3,390.00, ladderized / TVET 7 fees 1,382.00, and so on.
 *   A course without a page of its own takes its majors' page (BSEd -> "BACHELOR OF SECONDARY EDUCATION:::MATHEMATICS").
 *   Pages of courses not in the system yet (ladderized, Senior High seamless, BSTM weekend) load when this is run
 *   again after the course is added.
 * - A course's (or the default list's) other miscellaneous fees are removed (soft deleted) so its list is the page.
 * Fee names and amounts are as printed; all are "per type" for all semesters unless the page says otherwise.
 * Safe to re-run. Saved assessments change only when the enrollment is re-assessed.
 */
class CollegeMiscFees20262027Seeder extends Seeder
{
    public const FILE = 'data/misc-college-2026-2027.csv';

    /** @var array<int, string> "BSIT: 15 fees, 5,877.00" for each course that got its own list */
    public array $loaded = [];

    /** @var array<int, string> pages whose course is not in the system */
    public array $skipped = [];

    public static function key(?string $text): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $text));
    }

    /**
     * The pages: "name|major" key => fee rows; the "All courses" list under "".
     *
     * @return Collection<string, Collection<int, array<string, string>>>
     */
    public static function lists(): Collection
    {
        $handle = fopen(database_path(self::FILE), 'r');
        $header = fgetcsv($handle, escape: '\\');
        $rows = collect();
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $rows->push(array_combine($header, $line));
        }
        fclose($handle);

        return $rows->groupBy(fn (array $r) => $r['course'] === '' ? '' : self::key($r['course']).'|'.self::key($r['major']));
    }

    /** The page of a course: its name and major, else (no major) the first page of the same name with a major. */
    public static function listFor(Program $program, ?Collection $lists = null): ?Collection
    {
        $lists ??= self::lists();
        $name = self::key($program->name);

        return $lists->get($name.'|'.self::key($program->major))
            ?? (blank($program->major) ? $lists->first(fn ($rows, $key) => $key !== '' && str_starts_with($key, $name.'|')) : null);
    }

    public function run(): void
    {
        $year = SchoolYear::query()->where('name', '2026-2027')->first();
        if (! $year) {
            $this->command?->warn('School year 2026-2027 not found; nothing loaded.');

            return;
        }
        $this->loadCollege($year);
        $this->command?->info('College miscellaneous fees loaded: '.implode('; ', $this->loaded));
        if ($this->skipped) {
            $this->command?->warn('Pages of courses not in the system: '.implode('; ', $this->skipped));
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
                $rows = self::listFor($program, $lists);
                if (! $rows) {
                    continue;
                }
                $used[] = $lists->search($rows, true);
                $this->apply($year, $program, $rows, $levels);
                $this->loaded[] = "{$program->code}: {$rows->count()} fees, ".number_format($rows->sum(fn ($r) => (float) $r['amount']), 2);
            }

            $this->skipped = $lists->except($used)->map(fn ($rows) => trim($rows->first()['course'].($rows->first()['major'] !== '' ? ':::'.$rows->first()['major'] : '')))->values()->all();
        });
    }

    /**
     * Make the course's (or, with no course, the "All courses" College) miscellaneous list the given rows.
     *
     * @param  Collection<int, array<string, string>>  $rows
     * @param  Collection<string, int>  $levels
     */
    private function apply(SchoolYear $year, ?Program $program, Collection $rows, Collection $levels): void
    {
        $list = fn () => Fee::query()->where('school_year_id', $year->id)->where('category', FeeCategory::Miscellaneous)
            ->when($program, fn ($q) => $q->where('program_id', $program->id), fn ($q) => $q->whereNull('program_id')->where('department', Department::College));

        $kept = [];
        foreach ($rows as $row) {
            $levelId = $row['year'] !== '' ? ($levels["COL{$row['year']}"] ?? null) : null;
            if ($row['year'] !== '' && ! $levelId) {
                continue;
            }
            $termType = $row['sem'] !== '' ? TermType::from($row['sem']) : null;
            $fee = $list()->where('name', $row['fee'])->where('grade_level_id', $levelId)->where('term_type', $termType)
                ->whereNull('subject_id')->whereNull('charge_to')->first()
                ?? new Fee(['school_year_id' => $year->id, 'category' => FeeCategory::Miscellaneous, 'name' => $row['fee'],
                    'department' => Department::College, 'program_id' => $program?->id, 'grade_level_id' => $levelId, 'term_type' => $termType]);
            $fee->fill([
                'basis' => FeeBasis::from($row['basis']), 'amount' => $row['amount'], 'is_active' => true,
                'yearly' => false, 'charged_once' => false, 'foreign_only' => false, 'is_optional' => false, 'counts_as_tuition' => false,
                'subject_category' => null,
            ])->save();
            $kept[] = $fee->id;
        }

        $list()->whereNotIn('id', $kept)->get()->each->delete();
    }
}
