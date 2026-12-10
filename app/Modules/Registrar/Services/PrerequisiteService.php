<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\SubjectCreditation;
use App\Modules\Registrar\Models\SubjectEquivalent;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;

/**
 * A prerequisite is met when the student has a Passed grade in it, or in an equivalent subject, in any enrollment.
 * Failed, INC, dropped or still in progress does not count. Curriculum subjects may also need a year standing
 * ("3rd Year standing") and co-requisites taken in the same term.
 */
class PrerequisiteService
{
    /**
     * Subject ids the student has passed. An elective slot of the student's curriculum
     * (e.g. "GE Elective 1") counts as passed when one of its options was passed.
     *
     * @param  Collection<int, int>|null  $passed  pass an externally restricted set of completed subjects
     * @return Collection<int, int>
     */
    public function passedSubjectIds(Student $student, ?Collection $passed = null): Collection
    {
        $passed ??= EnrollmentSubject::query()
            ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id))
            ->where('remark', SubjectRemark::Passed)
            ->pluck('subject_id');

        // Subjects credited from studies elsewhere (Subject Units Creditation) count as passed.
        $passed = $passed->merge(SubjectCreditation::query()->where('student_id', $student->id)->pluck('subject_id'));

        // A passed subject also passes its equivalents.
        $passed = $passed->merge($this->equivalentIds($passed))->unique()->values();

        if ($student->curriculum_id) {
            $slots = CurriculumSubject::query()
                ->where('curriculum_id', $student->curriculum_id)
                ->whereHas('options', fn ($q) => $q->whereIn('subjects.id', $passed))
                ->pluck('subject_id');
            $passed = $passed->merge($slots)->unique()->values();
        }

        return $passed;
    }

    /**
     * Subjects equivalent to any of the given ones.
     *
     * @param  Collection<int, int>  $subjectIds
     * @return Collection<int, int>
     */
    public function equivalentIds(Collection $subjectIds): Collection
    {
        if ($subjectIds->isEmpty()) {
            return collect();
        }

        return SubjectEquivalent::query()->whereIn('subject_id', $subjectIds)->pluck('equivalent_subject_id')->unique()->values();
    }

    /**
     * What the student still lacks for a curriculum subject: prerequisites not passed, the year standing when the
     * student's year level is lower, and (when $load is given) co-requisites neither passed nor in that load.
     *
     * @param  Collection<int, int>|null  $passed  pass in passedSubjectIds() when checking many subjects
     * @param  GradeLevel|null  $level  the student's year level for this term (default: their current standing)
     * @param  Collection<int, int>|null  $load  subject ids taken in the same term; null = co-requisites not checked
     * @return array<int, string> e.g. ["ITCC 002", "co-requisite ITCC 003L", "3rd Year standing"]
     */
    public function missing(Student $student, CurriculumSubject $row, ?Collection $passed = null, ?GradeLevel $level = null, ?Collection $load = null): array
    {
        $passed ??= $this->passedSubjectIds($student);
        $missing = $this->unmet($student, $row, $passed)->pluck('code')->all();

        if ($load !== null) {
            foreach ($row->corequisites as $coreq) {
                if (! $passed->contains($coreq->id) && ! $load->contains($coreq->id)) {
                    $missing[] = "co-requisite {$coreq->code}";
                }
            }
        }

        $standing = $row->standing_grade_level_id ? $row->standingLevel : null;
        $level ??= $student->gradeLevel;
        if ($standing && (! $level || $level->sort_order < $standing->sort_order)) {
            $missing[] = "{$standing->name} standing";
        }

        return $missing;
    }

    /** What the student lacks to add a subject to an enrollment: as missing(), with the enrollment's load. */
    public function missingForEnrollment(Enrollment $enrollment, Subject $subject): array
    {
        $row = $this->curriculumLine($enrollment->curriculum, $subject);
        if (! $row) {
            return [];
        }

        $load = $enrollment->subjects()->get()->reject->isDropped()->pluck('subject_id');

        return $this->missing($enrollment->student, $row, null, $enrollment->gradeLevel, $load);
    }

    /** The curriculum line for a subject, or for the elective slot it is an option of. */
    public function curriculumLine(?Curriculum $curriculum, Subject $subject): ?CurriculumSubject
    {
        if (! $curriculum) {
            return null;
        }

        $with = ['prerequisites', 'corequisites', 'standingLevel'];

        return $curriculum->subjects()->with($with)->where('subject_id', $subject->id)->first()
            ?? $curriculum->subjects()->with($with)->whereHas('options', fn ($q) => $q->where('subjects.id', $subject->id))->first();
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
