<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Students\Models\Student;

/**
 * Student Residency Evaluation (Registrar > Student Course Evaluation): the curriculum checklist with every grade on
 * record (old records included), plus the student's course, year level, units taken and GWA / general average.
 */
class ResidencyEvaluationService
{
    public function __construct(private ChecklistService $checklists) {}

    /** @return array<string, mixed> ChecklistService::build() plus course, year, units_taken, average, uses_points */
    public function evaluate(Student $student): array
    {
        $student->loadMissing(['program', 'gradeLevel', 'curriculum.program']);
        $checklist = $this->checklists->build($student);
        $curriculum = $checklist['curriculum'];

        $enrollments = $student->enrollments()->with(['term.schoolYear', 'gradeLevel', 'program', 'subjects.subject'])->get()
            ->reject(fn (Enrollment $e) => $e->status === EnrollmentStatus::Withdrawn)
            ->sortByDesc(fn (Enrollment $e) => [$e->term->schoolYear->starts_on?->timestamp ?? 0, $e->term_id]);
        $latest = $enrollments->first();
        $level = $latest?->gradeLevel ?? $student->gradeLevel;
        $program = $student->program ?? $latest?->program;
        $department = $curriculum?->department ?? $program?->department ?? $level?->department;
        $usesPoints = $department?->usesPointScale() ?? false;

        $lines = $enrollments->flatMap(fn (Enrollment $e) => $e->subjects)
            ->filter(fn (EnrollmentSubject $line) => $line->enrollment->gradeLevel->department === $department && ! $line->remark?->isDropped());
        $graded = $lines->filter(fn (EnrollmentSubject $line) => $line->final_grade !== null
            && in_array($line->remark, [SubjectRemark::Passed, SubjectRemark::Failed], true));

        return [
            ...$checklist,
            'course' => $curriculum?->program_title ?: ($program?->name ? mb_strtoupper($program->name) : $department?->getLabel()),
            'year' => $level?->name,
            'units_taken' => $lines->sum(fn (EnrollmentSubject $line) => $line->unitsEnrolled()),
            'average' => $graded->isEmpty() ? null : ($usesPoints
                ? ReportCardService::weighted($graded->map(fn (EnrollmentSubject $line) => ['grade' => (float) $line->final_grade, 'units' => $line->unitsEnrolled()])->values())
                : $graded->avg('final_grade')),
            'uses_points' => $usesPoints,
        ];
    }
}
