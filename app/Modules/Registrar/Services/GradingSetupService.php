<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Grade;
use App\Modules\Registrar\Models\GradingSetup;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Grading setup per school year and department (Registrar setup > School Years > Grading): grading periods and their
 * weights, passing and lowest grade. College grades are entered as 1.00-5.00; Senior High and Basic Education as
 * percentages.
 * A school year without its own setup uses the latest earlier one, else the defaults in config/grading.php.
 *
 * @phpstan-type Rules array{periods: array<string, string>, weights: array<string, float>, entry: string, passing: float, lowest: float, conversion: array<int, array{min: float, grade: float}>}
 */
class GradingSetupService
{
    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    /**
     * The grading rules of a department in a school year.
     *
     * @return array{periods: array<string, string>, weights: array<string, float>, entry: string, passing: float, lowest: float, conversion: array<int, array{min: float, grade: float}>}
     */
    public function rules(Department $department, ?int $schoolYearId = null): array
    {
        return $this->cache["{$department->value}:{$schoolYearId}"] ??= $this->resolve($department, $schoolYearId);
    }

    /** True when the school year's setup is its own (not carried from an earlier year or the defaults). */
    public function hasOwnSetup(SchoolYear $year, Department $department): bool
    {
        return GradingSetup::query()->where('school_year_id', $year->id)->where('department', $department)->exists();
    }

    /** True once grades are encoded for the department in the school year: its periods and entry are then fixed. */
    public function hasGrades(SchoolYear $year, Department $department): bool
    {
        return Grade::query()->whereHas('enrollmentSubject.enrollment', fn (Builder $q) => $this->inYear($q, $year, $department))->exists();
    }

    /**
     * Save a department's setup for a school year. Once grades are encoded, the periods and the way grades are
     * entered can't change; weights, passing grade and the conversion table can, and the final grades are then
     * recomputed. Returns how many subjects' final grades were recomputed.
     *
     * @param  array{periods?: array<int, array{key?: ?string, label?: ?string, weight?: mixed}>, entry?: ?string, passing?: mixed, lowest?: mixed, conversion?: array<int, array{min?: mixed, grade?: mixed}>}  $data
     *
     * @throws ValidationException
     */
    public function save(SchoolYear $year, Department $department, array $data): int
    {
        $usesPoints = $department->usesPointScale();
        $label = $department->getLabel();
        $periods = $this->periods($data['periods'] ?? [], $label);
        // College grades are entered as 1.00-5.00; Senior High and Basic Education as percentages (100 base).
        $entry = $usesPoints ? GradingSetup::ENTRY_POINTS : GradingSetup::ENTRY_PERCENTAGE;
        $lowest = (float) ($data['lowest'] ?? config('grading.percentage_min'));
        $passing = $usesPoints ? null : (float) ($data['passing'] ?? 0);

        if ($lowest < 0 || $lowest >= 100) {
            $this->fail("{$label}: the lowest grade must be from 0 to below 100.");
        }
        if (! $usesPoints && ($passing <= $lowest || $passing > 100)) {
            $this->fail("{$label}: the passing grade must be above the lowest grade ({$lowest}) and at most 100.");
        }

        if ($this->hasGrades($year, $department)) {
            $current = $this->rules($department, $year->id);
            if (array_keys($current['periods']) !== array_column($periods, 'key') || $current['entry'] !== $entry) {
                $this->fail("{$label}: grades are already encoded in {$year->name}, so the grading periods and how grades are entered can't change. Weights and the passing grade can.");
            }
        }

        return DB::transaction(function () use ($year, $department, $periods, $entry, $passing, $lowest) {
            GradingSetup::query()->updateOrCreate(
                ['school_year_id' => $year->id, 'department' => $department],
                ['periods' => $periods, 'entry' => $entry, 'passing' => $passing, 'lowest' => $lowest, 'conversion' => null],
            );
            $this->cache = [];

            // Final grades of the school year follow the new weights and passing grade (audited).
            $grading = app(GradingService::class);
            $subjects = EnrollmentSubject::query()
                ->whereHas('enrollment', fn (Builder $q) => $this->inYear($q, $year, $department))
                ->whereHas('grades')
                ->with(['grades', 'enrollment.gradeLevel', 'enrollment.term'])
                ->get();
            $subjects->each(fn (EnrollmentSubject $s) => $grading->recomputeFinal($s));

            return $subjects->count();
        });
    }

    /** Forget the rules read in this request (after a change). */
    public function forget(): void
    {
        $this->cache = [];
    }

    /** @return array<string, mixed> */
    private function resolve(Department $department, ?int $schoolYearId): array
    {
        $row = null;
        if ($schoolYearId) {
            $row = GradingSetup::query()->where('school_year_id', $schoolYearId)->where('department', $department)->first();
            $startsOn = $row ? null : SchoolYear::query()->whereKey($schoolYearId)->value('starts_on');
            $row ??= $startsOn ? GradingSetup::query()
                ->where('department', $department)
                ->whereHas('schoolYear', fn (Builder $q) => $q->where('starts_on', '<', $startsOn))
                ->get()->sortByDesc(fn (GradingSetup $s) => $s->schoolYear->starts_on)->first() : null;
        }

        return $row ? $this->fromSetup($row, $department) : $this->defaults($department);
    }

    /** @return array<string, mixed> the defaults of config/grading.php */
    public function defaults(Department $department): array
    {
        $config = $department->grading();
        $usesPoints = $department->usesPointScale();

        return [
            'periods' => $config['periods'],
            'weights' => array_map(fn () => 1.0, $config['periods']),
            'entry' => $usesPoints ? GradingSetup::ENTRY_POINTS : GradingSetup::ENTRY_PERCENTAGE,
            'passing' => (float) $config['passing'],
            'lowest' => (float) config('grading.percentage_min'),
            'conversion' => collect(config('grading.conversion', []))
                ->map(fn ($grade, $min) => ['min' => (float) $min, 'grade' => (float) $grade])->sortByDesc('min')->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function fromSetup(GradingSetup $setup, Department $department): array
    {
        $periods = collect($setup->periods);
        $usesPoints = $department->usesPointScale();

        return [
            'periods' => $periods->pluck('label', 'key')->all(),
            'weights' => $periods->mapWithKeys(fn (array $p) => [$p['key'] => (float) ($p['weight'] ?? 1)])->all(),
            'entry' => $usesPoints ? GradingSetup::ENTRY_POINTS : GradingSetup::ENTRY_PERCENTAGE,
            // Points: the passing point grade stays the school's (3.00); the conversion decides the grade.
            'passing' => $usesPoints ? (float) $department->grading()['passing'] : (float) $setup->passing,
            'lowest' => (float) ($setup->lowest ?? config('grading.percentage_min')),
            'conversion' => collect($setup->conversion ?? $this->defaults($department)['conversion'])
                ->map(fn (array $r) => ['min' => (float) $r['min'], 'grade' => (float) $r['grade']])->sortByDesc('min')->values()->all(),
        ];
    }

    /**
     * Periods from the form: label and weight; the key of a period already set is kept, a new one is made from
     * its label (e.g. "Pre-final" => prefinal).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array{key: string, label: string, weight: float}>
     */
    private function periods(array $rows, string $department): array
    {
        $periods = [];
        foreach (array_values($rows) as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $weight = (float) ($row['weight'] ?? 0);
            if ($label === '') {
                $this->fail("{$department}: every grading period needs a name.");
            }
            if ($weight <= 0 || $weight > 100) {
                $this->fail("{$department}: the weight of {$label} must be above 0 and at most 100.");
            }
            $key = filled($row['key'] ?? null) ? (string) $row['key'] : Str::limit(Str::slug($label, ''), 20, '');
            if ($key === '' || isset($periods[$key]) || in_array(mb_strtolower($label), array_map(fn ($p) => mb_strtolower($p['label']), $periods), true)) {
                $this->fail("{$department}: grading period names must be different from each other.");
            }
            $periods[$key] = ['key' => $key, 'label' => $label, 'weight' => $weight];
        }
        if ($periods === [] || count($periods) > 6) {
            $this->fail("{$department}: set 1 to 6 grading periods.");
        }

        return array_values($periods);
    }

    private function inYear(Builder $enrollments, SchoolYear $year, Department $department): Builder
    {
        return $enrollments
            ->whereHas('term', fn (Builder $q) => $q->where('school_year_id', $year->id))
            ->whereHas('gradeLevel', fn (Builder $q) => $q->where('department', $department));
    }

    /** @throws ValidationException */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['grading' => $message]);
    }
}
