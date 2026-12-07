<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Grade;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grade encoding and final-grade computation. Rules come from config/grading.php.
 */
class GradingService
{
    /** @return array<string, string> period key => label */
    public function periods(Department $department): array
    {
        return $department->grading()['periods'];
    }

    /**
     * Record (or change) one period grade and recompute the subject's final grade.
     * Changing a grade that was already recorded requires a reason; the change is audited.
     *
     * @throws ValidationException
     */
    public function encode(EnrollmentSubject $subject, string $period, float|string $value, ?User $by = null, ?string $reason = null): Grade
    {
        $department = $subject->enrollment->gradeLevel->department;
        $value = round((float) $value, 2);

        if (! array_key_exists($period, $this->periods($department))) {
            throw ValidationException::withMessages(['period' => "Unknown grading period [{$period}] for {$department->getLabel()}."]);
        }

        if ($subject->remark?->isDropped()) {
            throw ValidationException::withMessages(['grade' => "{$subject->subject->code} was dropped; it can't be graded."]);
        }

        $this->assertValid($department, $value);

        return DB::transaction(function () use ($subject, $period, $value, $by, $reason) {
            $grade = $subject->grades()->firstOrNew(['period' => $period]);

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

            $this->recomputeFinal($subject->fresh(['grades', 'enrollment.gradeLevel']));

            return $grade;
        });
    }

    /**
     * Final = average of all periods, once every period is graded.
     * Percentage: rounded to whole number. Points: rounded to the nearest scale step.
     */
    public function recomputeFinal(EnrollmentSubject $subject): EnrollmentSubject
    {
        if (in_array($subject->remark, [...SubjectRemark::dropped(), SubjectRemark::Incomplete], true)) {
            return $subject;
        }

        $department = $subject->enrollment->gradeLevel->department;
        $periods = array_keys($this->periods($department));
        $grades = $subject->grades->whereIn('period', $periods);

        if ($grades->count() < count($periods)) {
            $subject->update(['final_grade' => null, 'remark' => null]);

            return $subject;
        }

        $average = $grades->avg(fn (Grade $g) => (float) $g->grade);
        $final = $department->usesPointScale() ? $this->snapToPointScale($average) : round($average);

        $subject->update([
            'final_grade' => $final,
            'remark' => $this->passes($department, $final) ? SubjectRemark::Passed : SubjectRemark::Failed,
        ]);

        return $subject;
    }

    /** Mark INC (incomplete) — clears the computed final grade until completed. */
    public function markIncomplete(EnrollmentSubject $subject): void
    {
        $subject->update(['final_grade' => null, 'remark' => SubjectRemark::Incomplete]);
    }

    public function passes(Department $department, float $final): bool
    {
        $passing = (float) $department->grading()['passing'];

        return $department->usesPointScale() ? $final <= $passing : $final >= $passing;
    }

    /** DepEd descriptor for a percentage grade, e.g. 91 => Outstanding. */
    /**
     * Academic honor for a general average (config grading.honors), or null: only for the departments in
     * grading.honors_departments and when no subject is failed.
     */
    public function honor(?float $average, \App\Modules\Registrar\Enums\Department $department, bool $hasFailed): ?string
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

    private function assertValid(Department $department, float $value): void
    {
        if ($department->usesPointScale()) {
            $scale = array_map('floatval', config('grading.points_scale'));
            if (! in_array($value, $scale, true)) {
                throw ValidationException::withMessages([
                    'grade' => 'Grade must be one of: '.implode(', ', array_map(fn ($s) => number_format($s, 2), $scale)).'.',
                ]);
            }

            return;
        }

        $min = (float) config('grading.percentage_min');
        if ($value < $min || $value > 100) {
            throw ValidationException::withMessages(['grade' => "Grade must be between {$min} and 100."]);
        }
    }
}
