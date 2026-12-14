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
    /** @return Collection<int, EnrollmentSubject> Latest earlier attempt by subject ID */
    public function priorAttempts(Enrollment $enrollment): Collection
    {
        $current = $this->termOrder($enrollment->term);

        return EnrollmentSubject::query()->with('enrollment.term.schoolYear')
            ->whereHas('enrollment', fn (Builder $query): Builder => $query
                ->where('student_id', $enrollment->student_id)->where('term_id', '!=', $enrollment->term_id))
            ->get()
            ->filter(function (EnrollmentSubject $attempt) use ($current): bool {
                $past = $this->termOrder($attempt->enrollment->term);

                return $past[0] < $current[0]
                    || ($past[0] === $current[0] && $past[1] > 0 && $current[1] > 0 && $past[1] < $current[1]);
            })
            ->sortByDesc(fn (EnrollmentSubject $attempt): array => [...$this->termOrder($attempt->enrollment->term), $attempt->id])
            ->unique('subject_id')->keyBy('subject_id');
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
