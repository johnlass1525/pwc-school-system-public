<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use Illuminate\Support\Collection;

/**
 * Data for one enrollment's report card (basic ed / SHS) or grade slip (college).
 */
class ReportCardService
{
    public function __construct(private GradingService $grading) {}

    /** @return array<string, mixed> */
    public function build(Enrollment $enrollment): array
    {
        $enrollment->loadMissing(['student', 'term.schoolYear', 'gradeLevel', 'program', 'section', 'subjects.subject', 'subjects.grades']);
        $department = $enrollment->gradeLevel->department;
        $periods = $this->grading->periods($department, $enrollment->term->school_year_id);
        $percentages = $department->usesPointScale() && ! $this->grading->entersPoints($department, $enrollment->term->school_year_id);

        // "Do not record grade" drops are left off printed records.
        $rows = $enrollment->subjects->reject->hide_on_records->sortBy('id')->map(fn (EnrollmentSubject $s) => [
            'code' => $s->subject->code,
            'name' => $s->subject->name,
            'units' => (float) $s->subject->units,
            'grades' => collect($periods)->map(fn ($label, $period) => $s->gradeFor($period)?->grade)->all(),
            'final' => $s->final_grade,
            'remark' => $s->remark?->getLabel(),
            'term' => $s->term?->getLabel(),
        ])->values();

        $average = $this->average($enrollment->subjects, $department->usesPointScale());

        return [
            'enrollment' => $enrollment,
            'student' => $enrollment->student,
            'department' => $department,
            'periods' => $periods,
            'rows' => $rows,
            'usesPoints' => $department->usesPointScale(),
            // College percentages converted to 1.00-5.00: periods are percentages, shown as typed.
            'periodPercentages' => $percentages,
            'showTerm' => $enrollment->subjects->contains(fn (EnrollmentSubject $s) => $s->term !== null),
            'average' => $average,
            'averageLabel' => $department->usesPointScale() ? 'General Weighted Average' : 'General Average',
            'descriptor' => ($average !== null && ! $department->usesPointScale()) ? $this->grading->descriptor($average) : null,
            'descriptors' => $department->usesPointScale() ? [] : config('grading.descriptors'),
            'honor' => $this->grading->honor($average, $department,
                $enrollment->subjects->contains(fn (EnrollmentSubject $s) => $s->remark === \App\Modules\Registrar\Enums\SubjectRemark::Failed)),
        ];
    }

    /**
     * General average once every subject (except dropped) has a final grade.
     * Percentage: plain average rounded to a whole number (DepEd).
     * Points: unit-weighted average to 2 decimals (GWA).
     *
     * @param  Collection<int, EnrollmentSubject>  $subjects
     */
    public function average(Collection $subjects, bool $usesPoints): ?float
    {
        $counted = $subjects->reject(fn (EnrollmentSubject $s) => (bool) $s->remark?->isDropped());

        if ($counted->isEmpty() || $counted->contains(fn (EnrollmentSubject $s) => $s->final_grade === null)) {
            return null;
        }

        if (! $usesPoints) {
            return round($counted->avg(fn ($s) => (float) $s->final_grade));
        }

        return self::weighted($counted->map(fn ($s) => ['grade' => (float) $s->final_grade, 'units' => (float) $s->subject->units]));
    }

    /** @param  Collection<int, array{grade: float, units: float}>  $items */
    public static function weighted(Collection $items): ?float
    {
        if ($items->isEmpty()) {
            return null;
        }

        $units = $items->sum('units');

        return $units > 0
            ? round($items->sum(fn ($i) => $i['grade'] * $i['units']) / $units, 2)
            : round($items->avg('grade'), 2);
    }
}
