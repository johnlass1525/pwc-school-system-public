<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Term;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentRepeats
{
    public const ENROLLMENT_STATUSES = [EnrollmentStatus::Enrolled, EnrollmentStatus::Completed];

    /** @return Collection<int, EnrollmentSubject> Latest earlier attempt by subject ID */
    public function priorAttempts(Enrollment $enrollment): Collection
    {
        return $this->priorAttemptsByStudent([$enrollment->student_id], $this->earlierTermIds($enrollment->term))
            ->get($enrollment->student_id, collect());
    }

    public function repeatStatus(EnrollmentSubject $subject, ?EnrollmentSubject $prior): ?string
    {
        return match (true) {
            $subject->isDropped() => null,
            $subject->repeat_reason !== null => 'Recorded repeat',
            $this->isRepeat($prior) => 'Repeat from history',
            default => null,
        };
    }

    /** @return list<array{enrollment: int, student_no: string, student: string, course: ?string, level: string, subjects: list<string>}> */
    public function repeatingStudents(Term $term): array
    {
        $earlierTerms = $this->earlierTermIds($term);
        $rows = collect();

        $term->enrollments()->whereIn('status', self::ENROLLMENT_STATUSES)
            ->with(['student', 'program', 'gradeLevel', 'subjects.subject'])
            ->chunkById(200, function (Collection $enrollments) use ($earlierTerms, $rows): void {
                $history = $this->priorAttemptsByStudent($enrollments->pluck('student_id')->all(), $earlierTerms);

                foreach ($enrollments as $enrollment) {
                    $previous = $history->get($enrollment->student_id, collect());
                    $repeats = $enrollment->subjects
                        ->filter(fn (EnrollmentSubject $subject): bool => $this->repeatStatus($subject, $previous->get($subject->subject_id)) !== null)
                        ->sortBy('subject.code');

                    if ($repeats->isEmpty()) {
                        continue;
                    }

                    $rows->push([
                        'enrollment' => $enrollment->id,
                        'student_no' => $enrollment->student->student_no,
                        'student' => $enrollment->student->full_name,
                        'course' => $enrollment->program?->code,
                        'level' => ProspectusService::yearLabel($enrollment->gradeLevel),
                        'subjects' => $repeats->map(fn (EnrollmentSubject $subject): string => "{$subject->subject->code} · {$subject->subject->name}")->values()->all(),
                    ]);
                }
            });

        return $rows->sortBy([['student', 'asc'], ['student_no', 'asc']])->values()->all();
    }

    /** @param  list<int>  $studentIds
     * @param  list<int>  $termIds
     * @return Collection<int, Collection<int, EnrollmentSubject>>
     */
    private function priorAttemptsByStudent(array $studentIds, array $termIds): Collection
    {
        return EnrollmentSubject::query()->with('enrollment.term.schoolYear')
            ->whereHas('enrollment', fn (Builder $query): Builder => $query
                ->whereIn('student_id', $studentIds)->whereIn('term_id', $termIds))
            ->get()
            ->groupBy(fn (EnrollmentSubject $attempt): int => $attempt->enrollment->student_id)
            ->map(fn (Collection $attempts): Collection => $attempts
                ->sortByDesc(fn (EnrollmentSubject $attempt): array => [...$this->termOrder($attempt->enrollment->term), $attempt->id])
                ->unique('subject_id')->keyBy('subject_id'));
    }

    /** @return list<int> */
    private function earlierTermIds(Term $term): array
    {
        $current = $this->termOrder($term);

        return Term::query()->whereHas('schoolYear', fn (Builder $query): Builder => $query->where('starts_on', '<=', $current[0]))
            ->get()->filter(function (Term $candidate) use ($current): bool {
                $past = $this->termOrder($candidate);

                return $past[0] < $current[0]
                    || ($past[0] === $current[0] && $past[1] > 0 && $current[1] > 0 && $past[1] < $current[1]);
            })->modelKeys();
    }

    public function isRepeat(?EnrollmentSubject $prior): bool
    {
        return in_array($prior?->remark, [SubjectRemark::Failed, SubjectRemark::Incomplete, ...SubjectRemark::dropped()], true);
    }

    public function record(Enrollment $enrollment, EnrollmentSubject $subject, User $actor, ?string $reason): void
    {
        DB::transaction(function () use ($enrollment, $subject, $actor, $reason): void {
            $current = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $line = $current->subjects()->lockForUpdate()->findOrFail($subject->id);
            if ($current->status !== EnrollmentStatus::Enrolled || $line->isDropped()) {
                throw ValidationException::withMessages(['reason' => 'Repeat designations can be changed only for subjects on the active load.']);
            }

            $line->forceFill([
                'repeat_reason' => $reason,
                'repeat_marked_by' => $reason !== null ? $actor->id : null,
                'repeat_marked_at' => $reason !== null ? now() : null,
            ])->save();
        }, attempts: 3);
    }

    /** @return array{string, int} */
    private function termOrder(Term $term): array
    {
        return [$term->schoolYear->starts_on->toDateString(), array_search($term->type, TermType::cases(), true)];
    }
}
