<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Grade;
use App\Modules\Registrar\Models\GradingSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grade encoding and final-grade computation. Rules come from the school year's grading setup
 * (GradingSetupService; defaults in config/grading.php).
 */
class GradingService
{
    public function __construct(private GradingSetupService $setup) {}

    /** @return array<string, string> period key => label, for the school year (its setup) */
    public function periods(Department $department, ?int $schoolYearId = null): array
    {
        return $this->setup->rules($department, $schoolYearId)['periods'];
    }

    /** @return array<string, mixed> the grading rules of the subject's department and school year */
    public function rulesFor(EnrollmentSubject $subject): array
    {
        $subject->loadMissing(['enrollment.gradeLevel', 'enrollment.term']);

        return $this->setup->rules($subject->enrollment->gradeLevel->department, $subject->enrollment->term?->school_year_id);
    }

    /** College with the point grade entered directly (not a percentage converted to it). */
    public function entersPoints(Department $department, ?int $schoolYearId = null): bool
    {
        return $department->usesPointScale() && $this->setup->rules($department, $schoolYearId)['entry'] === GradingSetup::ENTRY_POINTS;
    }

    /** What to type, for the Encode grades page. */
    public function scaleHint(Department $department, ?int $schoolYearId = null): string
    {
        $rules = $this->setup->rules($department, $schoolYearId);
        $weights = count(array_unique($rules['weights'])) > 1
            ? ' Weights: '.collect($rules['periods'])->map(fn ($label, $key) => $label.' '.self::number($rules['weights'][$key]))->implode(', ').'.'
            : '';

        if ($this->entersPoints($department, $schoolYearId)) {
            return 'College scale: 1.00 (highest) to 3.00 (passing), 5.00 failed, in steps of 0.25.'.$weights;
        }
        $lowest = self::number($rules['lowest']);
        if ($department->usesPointScale()) {
            $pass = collect($rules['conversion'])->filter(fn ($r) => $r['grade'] <= $rules['passing'])->min('min');

            return "Percentage: {$lowest} to 100. The final percentage is converted to 1.00-5.00 (".self::number((float) $pass)."% and up passes).{$weights}";
        }

        return "Percentage: {$lowest} to 100, passing ".self::number($rules['passing']).'.'.$weights;
    }

    /**
     * Record (or change) one period grade and recompute the subject's final grade.
     * Changing a grade that was already recorded requires a reason; the change is audited.
     * A submitted or verified grade sheet can't be changed here; Grade Modification passes $afterVerification.
     *
     * @throws ValidationException
     */
    public function encode(EnrollmentSubject $subject, string $period, float|string $value, ?User $by = null, ?string $reason = null, bool $afterVerification = false): Grade
    {
        $department = $subject->enrollment->gradeLevel->department;
        $value = round((float) $value, 2);
        $rules = $this->rulesFor($subject);

        if (! array_key_exists($period, $rules['periods'])) {
            throw ValidationException::withMessages(['period' => "Unknown grading period [{$period}] for {$department->getLabel()}."]);
        }

        if ($subject->remark?->isDropped()) {
            throw ValidationException::withMessages(['grade' => "{$subject->subject->code} was dropped; it can't be graded."]);
        }

        $this->assertValid($department, $value, $rules);

        return DB::transaction(function () use ($subject, $period, $value, $by, $reason, $afterVerification): Grade {
            $sheets = app(GradeSheetService::class);
            $sheets->touch($subject, $period);
            if (! $afterVerification) {
                $sheets->assertEditable($subject, $period, lockForUpdate: true);
            }

            $grade = $subject->grades()->lockForUpdate()->firstOrNew(['period' => $period]);

            if ($grade->exists) {
                if ((float) $grade->grade === $value) {
                    return $grade;
                }
                if (blank($reason)) {
                    throw ValidationException::withMessages(['change_reason' => 'A reason is required to change a recorded grade.']);
                }
            }

            $grade->fill([
                'grade' => $value,
                'encoded_by' => $by?->id,
                'change_reason' => $grade->exists ? $reason : null,
            ])->save();

            $this->recomputeFinal($subject->fresh(['grades', 'enrollment.gradeLevel', 'enrollment.term']));

            return $grade;
        }, attempts: 3);
    }

    /**
     * Final = weighted average of the periods (school year's setup), once every period is graded.
     * Percentage: rounded to a whole number. College percentages: rounded, then converted to 1.00-5.00 with the
     * conversion table. Points entered directly: rounded to the nearest scale step.
     */
    public function recomputeFinal(EnrollmentSubject $subject): EnrollmentSubject
    {
        if (in_array($subject->remark, [...SubjectRemark::dropped(), SubjectRemark::Incomplete], true)) {
            return $subject;
        }

        $department = $subject->enrollment->gradeLevel->department;
        $rules = $this->rulesFor($subject);
        $periods = array_keys($rules['periods']);
        $grades = $subject->grades->whereIn('period', $periods);

        if ($grades->count() < count($periods)) {
            $subject->update(['final_grade' => null, 'final_percentage' => null, 'remark' => null]);

            return $subject;
        }

        $weights = collect($periods)->mapWithKeys(fn (string $p) => [$p => (float) ($rules['weights'][$p] ?? 1)]);
        $average = $grades->sum(fn (Grade $g) => (float) $g->grade * $weights[$g->period]) / $weights->sum();
        $percentage = null;

        if (! $department->usesPointScale()) {
            $final = round($average);
        } elseif ($rules['entry'] === GradingSetup::ENTRY_POINTS) {
            $final = $this->snapToPointScale($average);
        } else {
            $percentage = round($average);
            $final = $this->convert($percentage, $rules['conversion']);
        }

        $subject->update([
            'final_grade' => $final,
            'final_percentage' => $percentage,
            'remark' => $this->passes($department, $final, $rules) ? SubjectRemark::Passed : SubjectRemark::Failed,
        ]);

        return $subject;
    }

    /**
     * College grade for a percentage: the first conversion row it reaches (highest first), else 5.00.
     *
     * @param  array<int, array{min: float, grade: float}>  $conversion
     */
    public function convert(float $percentage, array $conversion): float
    {
        foreach (collect($conversion)->sortByDesc('min') as $row) {
            if ($percentage >= $row['min']) {
                return (float) $row['grade'];
            }
        }

        return (float) max(config('grading.points_scale'));
    }

    /** Mark INC (incomplete) — clears the computed final grade until completed. */
    public function markIncomplete(EnrollmentSubject $subject): void
    {
        $subject->update(['final_grade' => null, 'final_percentage' => null, 'remark' => SubjectRemark::Incomplete]);
    }

    /** @param  array<string, mixed>|null  $rules  the school year's setup; the defaults when not given */
    public function passes(Department $department, float $final, ?array $rules = null): bool
    {
        $passing = (float) ($rules['passing'] ?? $department->grading()['passing']);

        return $department->usesPointScale() ? $final <= $passing : $final >= $passing;
    }

    /** 75.00 => "75", 87.50 => "87.5". */
    /**
     * The "Grade Equivalent" box of a printed grade sheet. College: each grade with its percentage range from the
     * school year's conversion table (1.00 = 99-100 ... 3.00 = 75-77, 5.00 below), then INC and Dropped.
     * Senior High and Basic Education: passing and failing percentage.
     *
     * @return list<array{string, string}>
     */
    public function gradeEquivalents(Department $department, ?int $schoolYearId = null): array
    {
        $rules = $this->setup->rules($department, $schoolYearId);
        if (! $department->usesPointScale()) {
            $passing = self::number($rules['passing']).'%';

            return [["{$passing} and above", 'Passed'], ["Below {$passing}", 'Failed'], ['INC', 'Incomplete'], ['Dropped', 'Dropped']];
        }

        $rows = [];
        $upper = 100;
        foreach ($rules['conversion'] as $row) {
            $min = (int) round($row['min']);
            $rows[] = [number_format($row['grade'], 2), $min === $upper ? (string) $min : "{$min}-{$upper}"];
            $upper = $min - 1;
        }
        $rows[] = [number_format((float) max(config('grading.points_scale')), 2), 'Below '.($upper + 1)];

        return [...$rows, ['INC', 'Incomplete'], ['Dropped', 'Dropped']];
    }

    public static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /** DepEd descriptor for a percentage grade, e.g. 91 => Outstanding. */
    /**
     * Academic honor for a general average (config grading.honors), or null: only for the departments in
     * grading.honors_departments and when no subject is failed.
     */
    public function honor(?float $average, Department $department, bool $hasFailed): ?string
    {
        if ($average === null || $hasFailed || ! in_array($department->value, config('grading.honors_departments', []), true)) {
            return null;
        }

        foreach (config('grading.honors', []) as $min => $label) {
            if ($average >= $min) {
                return $label;
            }
        }

        return null;
    }

    public function descriptor(float $grade): string
    {
        foreach (config('grading.descriptors') as $min => $label) {
            if ($grade >= $min) {
                return $label;
            }
        }

        return '';
    }

    private function snapToPointScale(float $average): float
    {
        $scale = config('grading.points_scale');
        $passing = (float) config('grading.departments.college.passing');

        if ($average > $passing) {
            return (float) max($scale);
        }

        return (float) collect($scale)
            ->filter(fn ($step) => $step <= $passing)
            ->sortBy(fn ($step) => [abs($step - $average), $step])
            ->first();
    }

    /** @param  array<string, mixed>  $rules */
    private function assertValid(Department $department, float $value, array $rules): void
    {
        if ($department->usesPointScale() && $rules['entry'] === GradingSetup::ENTRY_POINTS) {
            $scale = array_map('floatval', config('grading.points_scale'));
            if (! in_array($value, $scale, true)) {
                throw ValidationException::withMessages([
                    'grade' => 'Grade must be one of: '.implode(', ', array_map(fn ($s) => number_format($s, 2), $scale)).'.',
                ]);
            }

            return;
        }

        $min = (float) $rules['lowest'];
        if ($value < $min || $value > 100) {
            throw ValidationException::withMessages(['grade' => 'Grade must be between '.self::number($min).' and 100.']);
        }
    }
}
