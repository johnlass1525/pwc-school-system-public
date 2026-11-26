<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;

/**
 * A prerequisite is met when the student has a Passed grade in it, in any enrollment.
 * Failed, INC, dropped or still in progress does not count.
 */
class PrerequisiteService
{
    /**
     * Subject ids the student has passed. An elective slot of the student's curriculum
     * (e.g. "GE Elective 1") counts as passed when one of its options was passed.
     *
     * @return Collection<int, int>
     */
    public function passedSubjectIds(Student $student): Collection
    {
        $passed = EnrollmentSubject::query()
            ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id))
            ->where('remark', SubjectRemark::Passed)
            ->pluck('subject_id')
            ->unique()
            ->values();

        if ($student->curriculum_id) {
            $slots = CurriculumSubject::query()
                ->where('curriculum_id', $student->curriculum_id)
                ->whereHas('options', fn ($q) => $q->whereIn('subjects.id', $passed))
                ->pluck('subject_id');
            $passed = $passed->merge($slots)->unique()->values();
        }

        return $passed;
    }

    /** The curriculum line for a subject, or for the elective slot it is an option of. */
    public function curriculumLine(?Curriculum $curriculum, Subject $subject): ?CurriculumSubject
    {
        if (! $curriculum) {
            return null;
        }

        return $curriculum->subjects()->with('prerequisites')->where('subject_id', $subject->id)->first()
            ?? $curriculum->subjects()->with('prerequisites')->whereHas('options', fn ($q) => $q->where('subjects.id', $subject->id))->first();
    }

    /**
     * Prerequisites of a subject (as defined in the curriculum) that the student hasn't passed.
     *
     * @param  Collection<int, int>|null  $passed  pass in passedSubjectIds() when checking many subjects
     * @return Collection<int, Subject>
     */
    public function unmet(Student $student, CurriculumSubject $row, ?Collection $passed = null): Collection
    {
        $passed ??= $this->passedSubjectIds($student);

        return $row->prerequisites->reject(fn (Subject $prereq) => $passed->contains($prereq->id))->values();
    }

    /** Unmet prerequisites of a subject in the student's curriculum (none if it isn't in the curriculum). */
    public function unmetForSubject(Student $student, ?Curriculum $curriculum, Subject $subject): Collection
    {
        $row = $this->curriculumLine($curriculum, $subject);

        return $row ? $this->unmet($student, $row) : collect();
    }

    /** "EDUC101, GE1" */
    public static function codes(Collection $subjects): string
    {
        return $subjects->pluck('code')->implode(', ');
    }
}
