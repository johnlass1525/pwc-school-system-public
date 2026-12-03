<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;

/** Counts for Enrollment > Reports: Enrollment Summary and Summary of Students from Previous School. */
class EnrollmentReportService
{
    /**
     * Enrolled students of a school year (and semester) by year level and course: male, female, total, block, irregular.
     *
     * @return array{rows: array<int, array{level: string, course: string, male: int, female: int, total: int, block: int, irregular: int}>, total: array{male: int, female: int, total: int, block: int, irregular: int}}
     */
    public function enrollmentSummary(int $schoolYearId, ?TermType $semester = null): array
    {
        $enrollments = Enrollment::query()->with(['student', 'gradeLevel', 'program'])
            ->where('status', EnrollmentStatus::Enrolled)
            ->whereHas('term', fn ($t) => $t->where('school_year_id', $schoolYearId)->when($semester, fn ($q) => $q->where('type', $semester)))
            ->get();

        $count = fn (Collection $group) => [
            'male' => $group->filter(fn (Enrollment $e) => $e->student?->sex === Sex::Male)->count(),
            'female' => $group->filter(fn (Enrollment $e) => $e->student?->sex === Sex::Female)->count(),
            'total' => $group->count(),
            'block' => $group->where('load_type', LoadType::Block)->count(),
            'irregular' => $group->where('load_type', LoadType::Irregular)->count(),
        ];

        $rows = $enrollments
            ->sortBy(fn (Enrollment $e) => [$e->gradeLevel?->sort_order, $e->program?->code])
            ->groupBy(fn (Enrollment $e) => $e->grade_level_id.'|'.$e->program_id)
            ->map(fn (Collection $group) => ['level' => (string) $group->first()->gradeLevel?->name, 'course' => (string) $group->first()->program?->code, ...$count($group)])
            ->values()
            ->all();

        return ['rows' => $rows, 'total' => $count($enrollments)];
    }

    /**
     * Students by the school they came from (Admission: last school attended), with the public / private school count.
     * Optionally only students admitted in a school year.
     *
     * @return array<int, array{school: string, total: int, male: int, female: int, public: int}>
     */
    public function previousSchools(?int $admittedSchoolYearId = null): array
    {
        return Student::query()
            ->when($admittedSchoolYearId, fn ($q) => $q->whereHas('entryTerm', fn ($t) => $t->where('school_year_id', $admittedSchoolYearId)))
            ->get(['id', 'sex', 'last_school', 'public_school'])
            ->groupBy(fn (Student $s) => mb_strtoupper(trim((string) $s->last_school)) ?: '(NOT GIVEN)')
            ->map(fn (Collection $group, string $school) => [
                'school' => $school,
                'total' => $group->count(),
                'male' => $group->where('sex', Sex::Male)->count(),
                'female' => $group->where('sex', Sex::Female)->count(),
                'public' => $group->where('public_school', true)->count(),
            ])
            ->sortBy([['total', 'desc'], ['school', 'asc']])
            ->values()
            ->all();
    }
}
