<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Graduation;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Graduates (old system's GRADUATES menu): candidates for graduation (students enrolled in their curriculum's last year
 * level, from the curriculum checklist), recording graduations and revoking them.
 */
class GraduationService
{
    public const READY = 'Ready to graduate';

    public const CANDIDATE = 'Candidate';

    public const DEFICIENT = 'Deficient';

    /** @var array<int, array<string, mixed>> student id => checklist totals, per request */
    private array $totals = [];

    public function __construct(private ChecklistService $checklist) {}

    /**
     * Enrollments of the term in the last year level of the student's curriculum, not yet graduated from it, with
     * their standing: Ready (every subject passed), Candidate (the rest are being taken) or Deficient.
     *
     * @param  iterable<int, Enrollment>|null  $enrollments  limit to these (already filtered) enrollments
     * @return Collection<int, array{enrollment: Enrollment, status: string, totals: array<string, mixed>}> keyed by enrollment id
     */
    public function finalYearEnrollments(Term|int|null $term = null, ?iterable $enrollments = null): Collection
    {
        $enrollments = (new EloquentCollection($enrollments ?? Enrollment::query()
            ->when($term, fn ($q) => $q->where('term_id', $term instanceof Term ? $term->id : $term))
            ->get()))
            ->filter(fn (Enrollment $e) => $e->status === EnrollmentStatus::Enrolled)
            ->load(['student.curriculum', 'gradeLevel']);

        $finalLevels = $this->finalLevels($enrollments->pluck('student.curriculum_id')->filter()->unique());
        $graduated = Graduation::query()->whereIn('student_id', $enrollments->pluck('student_id'))
            ->get(['student_id', 'curriculum_id'])->map(fn (Graduation $g) => "{$g->student_id}:{$g->curriculum_id}")->all();

        return $enrollments
            ->filter(fn (Enrollment $e) => $e->student?->curriculum_id
                && ($finalLevels[$e->student->curriculum_id] ?? null) === $e->grade_level_id
                && ! in_array("{$e->student_id}:{$e->student->curriculum_id}", $graduated, true))
            ->mapWithKeys(fn (Enrollment $e) => [$e->id => [
                'enrollment' => $e,
                'totals' => $totals = $this->totals($e->student),
                'status' => $this->status($totals),
            ]]);
    }

    /** @return array<string, mixed> units required / earned / in progress, subjects, passed, remaining, in_progress */
    public function totals(Student $student): array
    {
        return $this->totals[$student->id] ??= (function () use ($student) {
            $checklist = $this->checklist->build($student);
            $rows = collect($checklist['terms'])->flatMap(fn ($t) => $t['rows']);

            return [...$checklist['totals'], 'in_progress' => $rows->where('status', ChecklistService::IN_PROGRESS)->count()];
        })();
    }

    /** @param  array<string, mixed>  $totals */
    public function status(array $totals): string
    {
        return match (true) {
            $totals['subjects'] > 0 && $totals['remaining'] === 0 => self::READY,
            $totals['subjects'] > 0 && $totals['remaining'] === $totals['in_progress'] => self::CANDIDATE,
            default => self::DEFICIENT,
        };
    }

    /**
     * Record the student's graduation from their curriculum. Every subject must be passed unless $checkCurriculum is
     * false (records completed before this system, with remarks). The student's status becomes Graduated.
     *
     * @param  array<string, mixed>  $data  graduated_on, honor?, special_order_no?, remarks?, term_id?
     *
     * @throws ValidationException
     */
    public function graduate(Student $student, array $data, ?User $by = null, bool $checkCurriculum = true): Graduation
    {
        $student->loadMissing('curriculum');
        if ($checkCurriculum) {
            if (! $student->curriculum) {
                throw ValidationException::withMessages(['student' => "{$student->full_name} has no curriculum to check."]);
            }
            $totals = $this->totals($student);
            if ($this->status($totals) !== self::READY) {
                throw ValidationException::withMessages(['student' => "{$student->full_name} still has {$totals['remaining']} subject(s) of the curriculum to pass."]);
            }
        } elseif (blank($data['remarks'] ?? null)) {
            throw ValidationException::withMessages(['remarks' => 'Say why the curriculum check is skipped (e.g. graduated before this system).']);
        }

        $curriculumId = $data['curriculum_id'] ?? $student->curriculum_id;
        if (Graduation::query()->where('student_id', $student->id)->where('curriculum_id', $curriculumId)->exists()) {
            throw ValidationException::withMessages(['student' => "{$student->full_name} is already recorded as a graduate of this course."]);
        }

        return DB::transaction(function () use ($student, $data, $by, $curriculumId) {
            $graduation = Graduation::query()->create([
                'student_id' => $student->id,
                'program_id' => $data['program_id'] ?? $student->program_id,
                'curriculum_id' => $curriculumId,
                'term_id' => $data['term_id'] ?? null,
                'department' => $student->curriculum?->department ?? $student->program?->department,
                'graduated_on' => $data['graduated_on'],
                'honor' => $data['honor'] ?? null,
                'special_order_no' => $data['special_order_no'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'recorded_by' => $by?->id,
            ]);
            $student->update(['status' => StudentStatus::Graduated]);

            return $graduation;
        });
    }

    /** Undo a graduation recorded by mistake (soft deleted, audited); the student is Active again if no graduation is left. */
    public function revoke(Graduation $graduation, string $reason): void
    {
        DB::transaction(function () use ($graduation, $reason) {
            $graduation->update(['remarks' => trim(($graduation->remarks ? "{$graduation->remarks}\n" : '')."Revoked: {$reason}")]);
            $graduation->delete();

            $student = $graduation->student;
            if ($student && $student->status === StudentStatus::Graduated && ! $student->graduations()->exists()) {
                $student->update(['status' => StudentStatus::Active]);
            }
        });
    }

    /**
     * @param  Collection<int, int>  $curriculumIds
     * @return array<int, int> curriculum id => grade level id of its last year level
     */
    private function finalLevels(Collection $curriculumIds): array
    {
        return CurriculumSubject::query()
            ->whereIn('curriculum_id', $curriculumIds)
            ->join('grade_levels', 'grade_levels.id', '=', 'curriculum_subjects.grade_level_id')
            ->orderBy('grade_levels.sort_order')
            ->get(['curriculum_subjects.curriculum_id', 'curriculum_subjects.grade_level_id'])
            ->mapWithKeys(fn ($row) => [$row->curriculum_id => $row->grade_level_id]) // the highest level wins
            ->all();
    }
}
