<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Tuition 2026-2027 from the old system's lists (E:\TUITION FEE.pdf for college, checked again against E:\TUITION FEE1.pdf
 * on 2026-12-11, and E:\TUITION FEE BED.pdf for basic ed).
 *
 * College (database/data/tuition-college-2026-2027.csv):
 * - "All courses" College tuition 791.03 per unit (the regular rate), for courses without their own tuition.
 * - Each course in the system whose code matches a row (ignoring case, spaces) gets its own tuition: one rate
 *   for all years, a rate per year level (evening programs: 550 / 500 / 450 / 400 / 350), or a total tuition.
 *   Majors ("BSED:::MATHEMATICS") count for the course when it has no row of its own. A major's row that leaves
 *   year levels blank takes them from the course's own row ("BFA FD - WkC:::Fashion Design" 1st-4th year plus
 *   "BFA FD - WkC" 5th year). Courses not in the system yet are picked up when this seeder (or only
 *   `loadCollege()`) is run again after they are added.
 * Basic ed (constants below): a yearly tuition per grade level for all strands, charged once a school year
 * (Senior High enrolls per semester); Senior High students from a public school get the "(Public)" rate.
 * One rate per grade level for everyone: the old list's Sunday High and Ciudades rates are not used.
 * Safe to re-run.
 */
class TuitionFees20262027Seeder extends Seeder
{
    public const FILE = 'data/tuition-college-2026-2027.csv';

    public const COLLEGE_RATE = 791.03;

    /** grade level code => yearly tuition */
    public const BASIC_ED = [
        'PN' => 35473, 'NUR' => 35473, 'K' => 35473,
        'G1' => 34628, 'G2' => 34628, 'G3' => 34628, 'G4' => 34628, 'G5' => 34628, 'G6' => 34628,
        'G7' => 35534, 'G8' => 35534, 'G9' => 35534, 'G10' => 35534,
        'G11' => 36301, 'G12' => 36301,
    ];

    /** Senior High "(Public)" tuition: grade level code => yearly tuition */
    public const SHS_PUBLIC = ['G11' => 16037, 'G12' => 15779];

    /** @var array<int, string> courses in the system that got their own tuition: "BSIT - EP: 550/500/450/400/350" */
    public array $loaded = [];

    /**
     * Senior High strands that get their own Grade 11 / 12 fees: the active ones (Academics, Tech Pro);
     * [null] = the "All courses" list when there are none.
     *
     * @return array<int, int|null>
     */
    public static function seniorHighStrands(): array
    {
        $ids = Program::query()->where('department', Department::SeniorHigh)->where('is_active', true)->orderBy('code')->pluck('id')->all();

        return $ids ?: [null];
    }

    public static function key(string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', $code));
    }

    /**
     * Rates by course code key: ['basis' => per_unit|total, 'all' => ?float, 'years' => [1 => float, ...]].
     *
     * @return array<string, array{course: string, basis: string, all: ?float, years: array<int, float>}>
     */
    public static function collegeRates(): array
    {
        $handle = fopen(database_path(self::FILE), 'r');
        $header = fgetcsv($handle, escape: '\\');
        $own = [];
        $majors = [];
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $r = array_combine($header, $line);
            $rate = [
                'course' => $r['course'],
                'basis' => $r['basis'],
                'all' => $r['all'] !== '' ? (float) $r['all'] : null,
                'years' => collect(range(1, 6))->mapWithKeys(fn ($y) => [$y => $r["y{$y}"]])->filter(fn ($v) => $v !== '')->map(fn ($v) => (float) $v)->all(),
            ];
            $key = self::key($r['course']);
            if ($r['major'] === '') {
                $own[$key] ??= $rate;
            } else {
                $majors[$key] ??= $rate;
            }
        }
        fclose($handle);

        return $own + $majors;
    }

    /**
     * The tuition row of a course (program): same code (and the same major, when both have one); else the longest
     * listed course its code starts with, with the same major (e.g. "BSBA - EP FM" major Financial Management ->
     * "BSBA - EP" / FINANCIAL MANAGEMENT); else the longest listed course without a major it starts with.
     *
     * @return array{course: string, basis: string, all: ?float, years: array<int, float>}|null
     */
    public static function rateFor(Program $program): ?array
    {
        static $rows = null;
        if ($rows === null) {
            $handle = fopen(database_path(self::FILE), 'r');
            $header = fgetcsv($handle, escape: '\\');
            $rows = [];
            while (($line = fgetcsv($handle, escape: '\\')) !== false) {
                $r = array_combine($header, $line);
                $rows[] = [
                    'course' => $r['course'], 'key' => self::key($r['course']), 'major' => self::majorKey($r['major']), 'basis' => $r['basis'],
                    'all' => $r['all'] !== '' ? (float) $r['all'] : null,
                    'years' => collect(range(1, 6))->mapWithKeys(fn ($y) => [$y => $r["y{$y}"]])->filter(fn ($v) => $v !== '')->map(fn ($v) => (float) $v)->all(),
                ];
            }
            fclose($handle);
        }

        $code = self::key($program->code);
        $major = self::majorKey((string) $program->major);
        $longest = fn (array $found) => $found ? collect($found)->sortByDesc(fn ($r) => strlen($r['key']))->first() : null;

        $exact = array_filter($rows, fn ($r) => $r['key'] === $code && ($r['major'] === '' || $major === '' || $r['major'] === $major));
        $rate = $exact
            ? collect($exact)->sortByDesc(fn ($r) => $r['major'] === $major)->first()
            : ($longest(array_filter($rows, fn ($r) => $major !== '' && $r['major'] === $major && str_starts_with($code, $r['key'])))
                ?? $longest(array_filter($rows, fn ($r) => $r['major'] === '' && str_starts_with($code, $r['key']))));

        // A major's rates per year level: year levels it leaves blank come from the course's own row.
        if ($rate && $rate['major'] !== '' && $rate['all'] === null) {
            $own = collect($rows)->first(fn ($r) => $r['key'] === $rate['key'] && $r['major'] === '' && $r['all'] === null);
            if ($own) {
                $rate['years'] += $own['years'];
                ksort($rate['years']);
            }
        }

        return $rate;
    }

    private static function majorKey(string $major): string
    {
        return preg_replace('/[^A-Z]/', '', mb_strtoupper($major));
    }

    public function run(): void
    {
        $year = SchoolYear::query()->where('name', '2026-2027')->first();
        if (! $year) {
            $this->command?->warn('School year 2026-2027 not found; nothing loaded.');

            return;
        }
        DB::transaction(function () use ($year) {
            $this->loadCollege($year);
            $this->loadBasicEd($year);
        });

        $this->command?->info('Tuition loaded. Courses with their own tuition: '.(implode('; ', $this->loaded) ?: 'none'));
    }

    /** The tuition fee matching $match (school year, Tuition, no course / level / charge to unless given), created or updated. */
    private function tuition(SchoolYear $year, array $match, array $values): Fee
    {
        return Fee::query()->updateOrCreate(
            ['school_year_id' => $year->id, 'category' => FeeCategory::Tuition, 'name' => 'Tuition', 'program_id' => null, 'grade_level_id' => null, 'charge_to' => null, ...$match],
            ['is_active' => true, 'yearly' => false, 'subject_id' => null, 'subject_category' => null, ...$values],
        );
    }

    /** College tuition only: the default list and each listed course's own tuition (basic ed is left as it is). */
    public function loadCollege(SchoolYear $year): void
    {
        $levels = GradeLevel::query()->pluck('id', 'code');
        DB::transaction(function () use ($year, $levels) {
            $tuition = fn (array $match, array $values): Fee => $this->tuition($year, $match, $values);

            // College default list.
            $tuition(['department' => Department::College], ['basis' => FeeBasis::PerUnit, 'amount' => self::COLLEGE_RATE]);

            // Courses in the system with a row in the list: their own tuition.
            foreach (Program::query()->where('department', Department::College)->get() as $program) {
                $rate = self::rateFor($program);
                if (! $rate) {
                    continue;
                }

                $kept = [];
                $basis = $rate['basis'] === 'total' ? FeeBasis::Fixed : FeeBasis::PerUnit;
                $course = ['department' => Department::College, 'program_id' => $program->id];
                if ($rate['all'] !== null) {
                    $kept[] = $tuition($course, ['basis' => $basis, 'amount' => $rate['all']])->id;
                }
                foreach ($rate['years'] as $y => $amount) {
                    if ($levelId = $levels["COL{$y}"] ?? null) {
                        $kept[] = $tuition([...$course, 'grade_level_id' => $levelId], ['basis' => $basis, 'amount' => $amount])->id;
                    }
                }

                Fee::query()->where('school_year_id', $year->id)->where('category', FeeCategory::Tuition)
                    ->where('program_id', $program->id)->whereNotIn('id', $kept)->get()->each->delete();
                $this->loaded[] = $program->code.': '.($rate['all'] !== null ? number_format($rate['all'], 2) : implode(' / ', array_map(fn ($a) => number_format($a, 2), $rate['years'])));
            }
        });
    }

    /** Basic ed tuition: yearly per grade level; Senior High per strand, regular and (Public). */
    public function loadBasicEd(SchoolYear $year): void
    {
        $levels = GradeLevel::query()->pluck('id', 'code');
        DB::transaction(function () use ($year, $levels) {
            $tuition = fn (array $match, array $values): Fee => $this->tuition($year, $match, $values);

            // Basic ed: yearly tuition per grade level. Senior High: per strand (Academics, Tech Pro), regular for
            // private school students and (Public) for public school students.
            $strands = self::seniorHighStrands();
            $shsKept = [];
            foreach (self::BASIC_ED as $code => $amount) {
                if (! ($levelId = $levels[$code] ?? null)) {
                    continue;
                }
                $department = GradeLevel::query()->find($levelId)->department;
                if ($department !== Department::SeniorHigh) {
                    $tuition(['department' => $department, 'grade_level_id' => $levelId], ['basis' => FeeBasis::Fixed, 'amount' => $amount, 'yearly' => true]);

                    continue;
                }
                foreach ($strands as $programId) {
                    $public = self::SHS_PUBLIC[$code] ?? null;
                    $shsKept[] = $tuition(['department' => $department, 'grade_level_id' => $levelId, 'program_id' => $programId, 'charge_to' => $public ? FeeChargeTo::NotPublicSchool : null],
                        ['basis' => FeeBasis::Fixed, 'amount' => $amount, 'yearly' => true])->id;
                    if ($public) {
                        $shsKept[] = $tuition(['department' => $department, 'grade_level_id' => $levelId, 'program_id' => $programId, 'charge_to' => FeeChargeTo::PublicSchool],
                            ['basis' => FeeBasis::Fixed, 'amount' => $public, 'yearly' => true, 'remarks' => 'SHS voucher (public school)'])->id;
                    }
                }
            }

            // Senior High tuition not of these strands (e.g. the earlier "All courses" Grade 11 / 12 rows).
            Fee::query()->where('school_year_id', $year->id)->where('category', FeeCategory::Tuition)
                ->whereIn('grade_level_id', array_filter([$levels['G11'] ?? null, $levels['G12'] ?? null]))
                ->whereNotIn('id', $shsKept)->get()->each->delete();
        });
    }
}
