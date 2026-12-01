<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Students\Models\Student;

/**
 * A student's full academic record, term by term.
 * College students get a Transcript of Records (units, GWA); basic ed students a permanent record.
 */
class TranscriptService
{
    /** @return array<string, mixed> */
    public function build(Student $student, bool $collegeOnly = false): array
    {
        $enrollments = $student->enrollments()
            ->with(['term.schoolYear', 'gradeLevel', 'program', 'subjects.subject'])
            ->get()
            ->when($collegeOnly, fn ($c) => $c->filter(fn (Enrollment $e) => $e->gradeLevel->department === Department::College))
            ->sortBy(fn (Enrollment $e) => [$e->term->schoolYear->starts_on->timestamp, $e->term_id])
            ->values();

        $isCollege = $enrollments->contains(fn (Enrollment $e) => $e->gradeLevel->department === Department::College);

        $terms = $enrollments->map(function (Enrollment $e) {
            $usesPoints = $e->gradeLevel->department->usesPointScale();

            return [
                'term' => $e->term->name,
                'level' => $e->gradeLevel->name,
                'program' => $e->program?->code,
                'status' => $e->status->getLabel(),
                'usesPoints' => $usesPoints,
                'rows' => $e->subjects->reject->hide_on_records->sortBy('id')->map(fn (EnrollmentSubject $s) => [
                    'code' => $s->subject->code,
                    'name' => $s->subject->name,
                    'units' => (float) $s->subject->units,
                    'final' => $s->final_grade,
                    'remark' => $s->remark?->getLabel() ?? 'No grade yet',
                ])->values(),
                'average' => app(ReportCardService::class)->average($e->subjects, $usesPoints),
            ];
        });

        // Overall college GWA and units earned, from subjects with a final grade.
        $collegeSubjects = $enrollments
            ->filter(fn (Enrollment $e) => $e->gradeLevel->department === Department::College)
            ->flatMap(fn (Enrollment $e) => $e->subjects)
            ->filter(fn (EnrollmentSubject $s) => $s->final_grade !== null && ! $s->remark?->isDropped());

        return [
            'student' => $student,
            'title' => $isCollege ? 'Transcript of Records' : "Learner's Permanent Academic Record",
            'isCollege' => $isCollege,
            'terms' => $terms,
            'unitsEarned' => $collegeSubjects->filter(fn ($s) => $s->remark === SubjectRemark::Passed)->sum(fn ($s) => (float) $s->subject->units),
            'gwa' => ReportCardService::weighted($collegeSubjects->map(fn ($s) => ['grade' => (float) $s->final_grade, 'units' => (float) $s->subject->units])->values()),
        ];
    }
}
