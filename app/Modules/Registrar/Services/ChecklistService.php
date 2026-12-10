<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\SubjectCreditation;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;

/**
 * Curriculum checklist (student evaluation): every subject of the student's curriculum with
 * what the student has done in it, units earned vs. required, and subjects taken outside it.
 */
class ChecklistService
{
    public const PASSED = 'Passed';

    public const IN_PROGRESS = 'Enrolled';

    public const FAILED = 'Failed';

    public const INCOMPLETE = 'INC';

    public const NOT_TAKEN = 'Not taken';

    public function __construct(private PrerequisiteService $prerequisites) {}

    /**
     * @param  Collection<int, EnrollmentSubject>|null  $visibleAttempts  student portal attempts with unreleased grades masked
     * @return array<string, mixed>
     */
    public function build(Student $student, ?Curriculum $curriculum = null, ?Collection $visibleAttempts = null): array
    {
        $curriculum ??= $student->curriculum;
        $student->loadMissing(['program', 'curriculum']);

        // Every subject the student has taken, latest attempt last.
        $taken = ($visibleAttempts ?? EnrollmentSubject::query()
            ->with(['subject', 'enrollment.term.schoolYear'])
            ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id))
            ->get()->toBase())
            ->sortBy(fn (EnrollmentSubject $s) => [$s->enrollment->term->schoolYear->starts_on->timestamp, $s->enrollment->term_id])
            ->groupBy('subject_id');

        // Curriculum subjects credited from studies elsewhere (Subject Units Creditation).
        $credits = SubjectCreditation::query()->with('subject')->where('student_id', $student->id)->get()->keyBy('subject_id');

        $passed = $this->prerequisites->passedSubjectIds($student, $visibleAttempts?->where('remark', SubjectRemark::Passed)->pluck('subject_id'));

        $rows = $curriculum
            ? $curriculum->subjects()->with(['subject', 'gradeLevel', 'prerequisites', 'corequisites', 'standingLevel', 'options'])->get()->sortBy(fn ($r) => [$r->termRank(), $r->sort_order, $r->id])
            : collect();

        // Attempts of the subject itself plus, for an elective slot, of any of its options.
        // Equivalent subjects count too (shiftees, students moved to a newer curriculum).
        $attemptsFor = fn (CurriculumSubject $r) => collect([$r->subject_id, ...$r->options->pluck('id')])
            ->pipe(fn (Collection $ids) => $ids->merge($this->prerequisites->equivalentIds($ids))->unique())
            ->flatMap(fn ($id) => $taken->get($id, collect()))
            ->sortBy(fn (EnrollmentSubject $s) => [$s->enrollment->term->schoolYear->starts_on->timestamp, $s->enrollment->term_id])
            ->values();

        $terms = $rows
            ->groupBy(fn (CurriculumSubject $r) => "{$r->gradeLevel->name} · {$r->term_type->getLabel()}")
            ->map(function (Collection $group, string $label) use ($attemptsFor, $passed, $student, $visibleAttempts, $credits): array {
                $subjects = $group->map(fn (CurriculumSubject $row) => $this->row($row, $attemptsFor($row), $passed, $student, $visibleAttempts !== null, $credits->get($row->subject_id)));

                return [
                    'label' => $label,
                    'units' => $subjects->sum('units'),
                    'units_credited' => $subjects->sum('credit_earned'),
                    'rows' => $subjects->values()->all(),
                ];
            })
            ->values();

        $all = $terms->flatMap(fn ($t) => $t['rows']);
        $curriculumSubjectIds = $rows->pluck('subject_id')->merge($rows->flatMap(fn ($r) => $r->options->pluck('id')));

        $others = $taken->except($curriculumSubjectIds->all())
            ->map(fn (Collection $attempts) => $this->attemptSummary($attempts, $visibleAttempts !== null))
            ->filter(fn ($row) => $row['status'] !== null)
            ->values();

        return [
            'student' => $student,
            'curriculum' => $curriculum,
            // College grades print as 1.50 / 2.00; Senior High percentages as whole numbers.
            'gradeDecimals' => $curriculum?->department?->usesPointScale() ? 2 : 0,
            'terms' => $terms->all(),
            'others' => $others->all(),
            'totals' => [
                'units_required' => $all->sum('units'),
                'units_earned' => $all->where('status', self::PASSED)->sum('units'),
                'units_in_progress' => $all->where('status', self::IN_PROGRESS)->sum('units'),
                'subjects' => $all->count(),
                'passed' => $all->where('status', self::PASSED)->count(),
                'remaining' => $all->whereNotIn('status', [self::PASSED])->count(),
            ],
        ];
    }

    /** @param  Collection<int, EnrollmentSubject>  $attempts */
    private function row(CurriculumSubject $r, Collection $attempts, Collection $passed, Student $student, bool $releasedOnly, ?SubjectCreditation $credit = null): array
    {
        $summary = $attempts->isNotEmpty() ? $this->attemptSummary($attempts, $releasedOnly) : null;
        if ($credit && ($summary['status'] ?? null) !== self::PASSED) {
            // Credited from studies elsewhere: passed, with the units credited.
            $summary = ['code' => $r->subject->code, 'name' => $r->subject->name, 'status' => self::PASSED, 'grade' => $credit->grade,
                'credit_earned' => (float) $credit->units_credited, 'term' => $credit->description(), 'attempts' => $summary['attempts'] ?? 0];
        }
        $missing = $this->prerequisites->missing($student, $r, $passed);
        $units = (float) $r->subject->units;
        $creditEarned = $summary['credit_earned'] ?? null;

        return [
            'code' => $r->subject->code,
            'name' => $r->subject->name,
            'units' => $units,
            'credit_earned' => $creditEarned === null ? null : min($units, $creditEarned),
            'prerequisites' => $r->requirementText(),
            'status' => $summary['status'] ?? self::NOT_TAKEN,
            'grade' => $summary['grade'] ?? null,
            'term' => $summary['term'] ?? null,
            'attempts' => $summary['attempts'] ?? 0,
            // For an elective slot: the option actually taken, e.g. "GEEL 001 Gender and Society".
            'taken_as' => ($summary && $summary['code'] !== $r->subject->code) ? "{$summary['code']} {$summary['name']}" : null,
            // Only matters for subjects still to be taken.
            'unmet' => ($summary['status'] ?? self::NOT_TAKEN) === self::PASSED ? '' : implode(', ', $missing),
        ];
    }

    /**
     * Best outcome over all attempts: passed beats in progress beats INC beats failed.
     * Dropped attempts and withdrawn enrollments are ignored.
     *
     * @param  Collection<int, EnrollmentSubject>  $attempts
     */
    private function attemptSummary(Collection $attempts, bool $releasedOnly): array
    {
        $counted = $attempts->reject(fn (EnrollmentSubject $s) => (bool) $s->remark?->isDropped()
            || $s->enrollment->status === EnrollmentStatus::Withdrawn);

        $pick = fn (callable $test) => $counted->filter($test)->last();

        $best = $pick(fn ($s) => $s->remark === SubjectRemark::Passed)
            ?? $pick(fn ($s) => $s->remark === null && $s->enrollment->status === EnrollmentStatus::Enrolled)
            ?? $pick(fn ($s) => $s->remark === SubjectRemark::Incomplete)
            ?? $pick(fn ($s) => $s->remark === SubjectRemark::Failed);

        $status = match (true) {
            $best === null && $releasedOnly && $counted->isNotEmpty() => 'Awaiting grade',
            $best === null => null,
            $best->remark === SubjectRemark::Passed => self::PASSED,
            $best->remark === SubjectRemark::Incomplete => self::INCOMPLETE,
            $best->remark === SubjectRemark::Failed => self::FAILED,
            default => self::IN_PROGRESS,
        };

        $shown = $best ?? $attempts->first();

        return [
            'code' => $shown->subject->code,
            'name' => $shown->subject->name,
            'units' => (float) $shown->subject->units,
            'status' => $status,
            'grade' => $best?->final_grade,
            'credit_earned' => match ($status) {
                self::PASSED => $best->unitsCredited(),
                self::FAILED => 0.0,
                default => null,
            },
            'term' => $best?->enrollment->term->name,
            'attempts' => $counted->count(),
        ];
    }

    public static function color(string $status): string
    {
        return match ($status) {
            self::PASSED => 'success',
            self::IN_PROGRESS => 'info',
            self::INCOMPLETE => 'warning',
            self::FAILED => 'danger',
            default => 'gray',
        };
    }
}
