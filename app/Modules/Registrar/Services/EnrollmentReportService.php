<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\ClassSchedule as CurriculumClass;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\SubjectChange;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Models\Audit;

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
     * Summary Report on Enrolment (old system's SUMMARY REPORT ON ENROLMENT PAGE): enrolled students of a school year
     * and term, optionally only those enrolled by a date or only foreign students, grouped by course program (the
     * course's classification, e.g. BACCALAUREATE) or by college (department); one row per course and major with male,
     * female and total per year level, and the total.
     *
     * @return list<array{title: string, levels: array<int, string>, rows: list<array{course: string, major: string, counts: array<int, array{m: int, f: int, t: int}>, total: int}>, totals: array{counts: array<int, array{m: int, f: int, t: int}>, total: int}}>
     */
    public function enrolmentSummaryReport(int $schoolYearId, ?TermType $term = null, ?string $asOf = null, bool $foreignOnly = false, string $groupBy = 'program'): array
    {
        $enrollments = Enrollment::query()->with(['student', 'gradeLevel', 'program', 'curriculum'])
            ->where('status', EnrollmentStatus::Enrolled)
            ->whereHas('term', fn ($t) => $t->where('school_year_id', $schoolYearId)->when($term, fn ($q) => $q->where('type', $term)))
            ->when($asOf, fn ($q) => $q->where(fn ($q) => $q->whereNull('enrolled_at')->orWhere('enrolled_at', '<=', Carbon::parse($asOf)->endOfDay()))
                ->where('created_at', '<=', Carbon::parse($asOf)->endOfDay()))
            ->get()
            ->when($foreignOnly, fn (Collection $c) => $c->filter(fn (Enrollment $e) => (bool) $e->student?->isForeign()));

        $department = fn (Enrollment $e) => $e->gradeLevel?->department ?? $e->program?->department;
        $groupTitle = fn (Enrollment $e) => mb_strtoupper($groupBy === 'college'
            ? (string) ($department($e)?->getLabel() ?? 'Others')
            : (string) ($e->program?->classification ?: ($e->program ? 'Unclassified' : ($department($e)?->getLabel() ?? 'Others'))));
        $levels = GradeLevel::query()->orderBy('sort_order')->get();

        return $enrollments->groupBy($groupTitle)->sortKeys()->map(function (Collection $group, string $title) use ($levels) {
            $levelIds = $group->pluck('grade_level_id')->unique()->all();
            $departments = $group->map(fn (Enrollment $e) => $e->gradeLevel?->department)->filter()->unique()->all();
            $columns = $levels->filter(fn (GradeLevel $l) => in_array($l->department, $departments, true) || in_array($l->id, $levelIds, true))
                ->mapWithKeys(fn (GradeLevel $l) => [$l->id => mb_strtoupper(trim(preg_replace('/\s+College$/i', '', (string) $l->name)))])->all();
            $count = fn (Collection $c) => collect($columns)->map(fn ($label, int $levelId) => [
                'm' => $c->where('grade_level_id', $levelId)->filter(fn (Enrollment $e) => $e->student?->sex === Sex::Male)->count(),
                'f' => $c->where('grade_level_id', $levelId)->filter(fn (Enrollment $e) => $e->student?->sex === Sex::Female)->count(),
                't' => $c->where('grade_level_id', $levelId)->count(),
            ])->all();

            $rows = $group->groupBy(fn (Enrollment $e) => ($e->program_id ?? 'level-'.$e->gradeLevel?->department?->value).'|'.self::major($e))
                ->map(fn (Collection $c) => [
                    'course' => mb_strtoupper((string) ($c->first()->program?->name ?? $c->first()->gradeLevel?->department?->getLabel() ?? '-')),
                    'major' => self::major($c->first()),
                    'counts' => $count($c),
                    'total' => $c->count(),
                ])
                ->sortBy([['course', 'asc'], ['major', 'asc']])->values()->all();

            return ['title' => $title, 'levels' => $columns, 'rows' => $rows, 'totals' => ['counts' => $count($group), 'total' => $group->count()]];
        })->values()->all();
    }

    /**
     * Reports - Student List Add/Dropped/Advised: one row per subject of the term's enrollments (withdrawn enrollments
     * left out), grouped by college (department) and sorted by student. "advised": the subjects on the load when the
     * student was enrolled, advised by whoever saved the enrollment; "added": subjects added later (change of subjects),
     * advised by whoever added them; "dropped": subjects dropped or withdrawn, with who dropped them and when.
     *
     * @param  array{school_year_id?: int|string|null, term_type?: string|null, department?: string|null, program_id?: int|string|null, student_no?: string|null}  $criteria  student_no matches the student ID or name
     * @return list<array{college: string, student_no: string, name: string, course: string, advised_by: string, advised_on: string, code: string, status: string, dropped_by: string, dropped_on: string}>
     */
    public function addDropAdvised(array $criteria, string $show = 'advised'): array
    {
        $enrollments = Enrollment::query()
            ->with(['student', 'gradeLevel', 'program', 'subjects.subject', 'subjectChanges.subject', 'subjectChanges.changer'])
            ->where('status', '!=', EnrollmentStatus::Withdrawn)
            ->whereHas('term', fn ($t) => $t->where('school_year_id', $criteria['school_year_id'] ?? null)
                ->when($criteria['term_type'] ?? null, fn ($q, $type) => $q->where('type', $type)))
            ->when($criteria['department'] ?? null, fn ($q, $department) => $q->whereHas('gradeLevel', fn ($l) => $l->where('department', $department)))
            ->when($criteria['program_id'] ?? null, fn ($q, $program) => $q->where('program_id', $program))
            ->when(preg_split('/[\s,]+/', trim((string) ($criteria['student_no'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), fn ($q, array $words) => $q->whereHas('student', function ($st) use ($words) {
                foreach ($words as $word) {
                    $st->where(fn ($w) => $w->where('student_no', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%")->orWhere('first_name', 'like', "%{$word}%"));
                }
            }))
            ->get();

        $advisers = Audit::query()->with('user')->where('auditable_type', (new Enrollment)->getMorphClass())->where('event', 'created')
            ->whereIn('auditable_id', $enrollments->modelKeys())->get()
            ->mapWithKeys(fn (Audit $audit) => [$audit->auditable_id => $audit->user?->name]);
        $date = fn ($at) => $at ? Carbon::parse($at)->format('n/j/Y') : '';

        $rows = $enrollments->flatMap(function (Enrollment $enrollment) use ($show, $advisers, $date) {
            $student = $enrollment->student;
            $year = preg_match('/\d+/', (string) $enrollment->gradeLevel?->name, $m) ? $m[0] : (string) $enrollment->gradeLevel?->name;
            $base = [
                'college' => mb_strtoupper((string) ($enrollment->gradeLevel?->department?->getLabel() ?? 'Others')),
                'student_no' => (string) $student?->student_no,
                'name' => $student ? mb_strtoupper("{$student->last_name}, {$student->first_name}".($student->middle_name ? ' '.mb_substr($student->middle_name, 0, 1).'.' : '')) : '',
                'course' => trim(($enrollment->program?->code ?? $enrollment->gradeLevel?->name).' - '.$year, ' -'),
                'sort' => mb_strtolower("{$student?->last_name} {$student?->first_name} {$student?->student_no}"),
                'dropped_by' => '',
                'dropped_on' => '',
            ];
            $changes = $enrollment->subjectChanges->sortBy('id');
            $added = $changes->where('action', 'add')->keyBy('subject_id');
            $adviser = fn (int $subjectId) => ($add = $added->get($subjectId))
                ? [$add->changer?->name ?? '', $date($add->created_at)]
                : [$advisers->get($enrollment->id) ?? '', $date($enrollment->enrolled_at ?? $enrollment->created_at)];

            return match ($show) {
                'added' => $added->map(fn (SubjectChange $c) => [...$base, 'advised_by' => $c->changer?->name ?? '', 'advised_on' => $date($c->created_at),
                    'code' => (string) $c->subject?->code, 'status' => 'Added', 'at' => $c->created_at])->values(),
                'dropped' => $changes->whereIn('action', ['drop', 'withdraw'])->map(function (SubjectChange $c) use ($base, $adviser, $date) {
                    [$by, $on] = $adviser($c->subject_id);

                    return [...$base, 'advised_by' => $by, 'advised_on' => $on, 'code' => (string) $c->subject?->code,
                        'status' => $c->action === 'withdraw' ? 'Withdrawn' : 'Dropped', 'dropped_by' => $c->changer?->name ?? '', 'dropped_on' => $date($c->created_at), 'at' => $c->created_at];
                })->values(),
                default => $enrollment->subjects->filter(fn ($line) => blank($line->taken_at) && ! $added->has($line->subject_id))
                    ->map(function ($line) use ($base, $adviser) {
                        [$by, $on] = $adviser($line->subject_id);

                        return [...$base, 'advised_by' => $by, 'advised_on' => $on, 'code' => (string) $line->subject?->code,
                            'status' => match ($line->remark?->value) {
                                'dropped' => 'Dropped', 'withdrawn' => 'Withdrawn', default => 'Advised'
                            }, 'at' => null];
                    })->values(),
            };
        });

        return $rows->sortBy([['college', 'asc'], ['sort', 'asc'], ['student_no', 'asc'], ['at', 'asc'], ['code', 'asc']])
            ->map(fn (array $row) => collect($row)->except(['sort', 'at'])->all())->values()->all();
    }

    /**
     * Lists of Students who Dropped Subjects (old system's page of that name): students of the offering school year and
     * term with a dropped or withdrawn subject, optionally dropped within a date range, or only those who dropped every
     * subject; filtered by student ID or name, college (department), course, major and year level. One row per
     * student, grouped by college ("COLLEGE EVENING" for an evening curriculum) and sorted by name.
     *
     * @param  array{school_year_id?: int|string|null, term_type?: string|null, from?: string|null, to?: string|null, all_dropped?: bool|null, search?: string|null, department?: string|null, program_id?: int|string|null, major?: string|null, grade_level_id?: int|string|null}  $criteria
     * @return list<array{college: string, student_no: string, name: string, course: string, subjects: string}>
     */
    public function droppedStudents(array $criteria): array
    {
        $dropped = array_map(fn (SubjectRemark $r) => $r->value, SubjectRemark::dropped());
        $words = preg_split('/[\s,]+/', trim((string) ($criteria['search'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);

        $enrollments = Enrollment::query()
            ->with(['student', 'gradeLevel', 'program', 'curriculum', 'subjects.subject'])
            ->whereHas('term', fn ($t) => $t->where('school_year_id', $criteria['school_year_id'] ?? null)
                ->when($criteria['term_type'] ?? null, fn ($q, $type) => $q->where('type', $type)))
            ->whereHas('subjects', fn ($line) => $line->whereIn('remark', $dropped)
                ->when($criteria['from'] ?? null, fn ($q, $from) => $q->whereDate('dropped_on', '>=', $from))
                ->when($criteria['to'] ?? null, fn ($q, $to) => $q->whereDate('dropped_on', '<=', $to)))
            ->when($words, fn ($q) => $q->whereHas('student', function ($st) use ($words) {
                foreach ($words as $word) {
                    $st->where(fn ($w) => $w->where('student_no', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%")->orWhere('first_name', 'like', "%{$word}%"));
                }
            }))
            ->when($criteria['department'] ?? null, fn ($q, $department) => $q->whereHas('gradeLevel', fn ($l) => $l->where('department', $department)))
            ->when($criteria['program_id'] ?? null, fn ($q, $program) => $q->where('program_id', $program))
            ->when($criteria['grade_level_id'] ?? null, fn ($q, $level) => $q->where('grade_level_id', $level))
            ->get()
            ->when(filled($criteria['major'] ?? null), fn (Collection $c) => $c->filter(fn (Enrollment $e) => self::major($e) === mb_strtoupper(trim((string) $criteria['major']))));

        $inRange = fn ($line) => (! ($criteria['from'] ?? null) || ($line->dropped_on && $line->dropped_on->toDateString() >= $criteria['from']))
            && (! ($criteria['to'] ?? null) || ($line->dropped_on && $line->dropped_on->toDateString() <= $criteria['to']));

        return $enrollments
            ->filter(fn (Enrollment $e) => ! ($criteria['all_dropped'] ?? false)
                || $e->subjects->filter(fn ($line) => blank($line->taken_at))->every(fn ($line) => $line->isDropped()))
            ->map(function (Enrollment $e) use ($inRange) {
                $student = $e->student;
                $evening = $e->curriculum?->class_schedule === CurriculumClass::Evening;
                $major = self::major($e);

                return [
                    'college' => mb_strtoupper(($e->gradeLevel?->department?->getLabel() ?? 'Others').($evening ? ' Evening' : '')),
                    'student_no' => (string) $student?->student_no,
                    'name' => $student ? mb_strtoupper("{$student->last_name}, {$student->first_name}".($student->middle_name ? ' '.mb_substr($student->middle_name, 0, 1).'.' : '')) : '',
                    'course' => mb_strtoupper((string) ($e->program?->name ?? $e->gradeLevel?->name)).($major !== '' ? " /{$major}" : ''),
                    'subjects' => $e->subjects->filter(fn ($line) => $line->isDropped() && $inRange($line))
                        ->map(fn ($line) => $line->subject?->code)->filter()->sort()->implode(', '),
                    'sort' => mb_strtolower("{$student?->last_name} {$student?->first_name} {$student?->student_no}"),
                ];
            })
            ->sortBy([['college', 'asc'], ['sort', 'asc']])
            ->map(fn (array $row) => collect($row)->except('sort')->all())->values()->all();
    }

    /**
     * Summary Report of Enrollee from Previous School (old system's page of that name): the students enrolled in a
     * school year (and term), optionally only those enrolled by a date, of one entry status (new, transferee, ...) or
     * one course classification, each with the school they came from (Admission: last school attended). One row per
     * student, sorted by previous school then name.
     *
     * @param  array{school_year_id?: int|string|null, term_type?: string|null, use_date?: bool|null, as_of?: string|null, status?: string|null, classification?: string|null}  $criteria
     * @return list<array{school: string, public: bool, student_no: string, name: string, sex: string, course: string, status: string}>
     */
    public function previousSchoolEnrollees(array $criteria): array
    {
        $asOf = ($criteria['use_date'] ?? false) && filled($criteria['as_of'] ?? null) ? Carbon::parse($criteria['as_of'])->endOfDay() : null;

        return Enrollment::query()->with(['student', 'gradeLevel', 'program'])
            ->where('status', EnrollmentStatus::Enrolled)
            ->whereHas('term', fn ($t) => $t->where('school_year_id', $criteria['school_year_id'] ?? null)
                ->when($criteria['term_type'] ?? null, fn ($q, $type) => $q->where('type', $type)))
            ->when($asOf, fn ($q) => $q->where(fn ($w) => $w->where('enrolled_at', '<=', $asOf)->orWhere(fn ($n) => $n->whereNull('enrolled_at')->where('created_at', '<=', $asOf))))
            ->when($criteria['status'] ?? null, fn ($q, $status) => $q->whereHas('student', fn ($st) => $st->where('entry_status', $status)))
            ->when($criteria['classification'] ?? null, fn ($q, $classification) => $q->whereHas('program', fn ($p) => $p->where('classification', $classification)))
            ->get()
            ->unique('student_id')
            ->map(function (Enrollment $e) {
                $student = $e->student;
                $year = preg_match('/\d+/', (string) $e->gradeLevel?->name, $m) ? $m[0] : (string) $e->gradeLevel?->name;

                return [
                    'school' => mb_strtoupper(trim((string) $student?->last_school)) ?: '(NOT GIVEN)',
                    'public' => (bool) $student?->public_school,
                    'student_no' => (string) $student?->student_no,
                    'name' => $student ? mb_strtoupper("{$student->last_name}, {$student->first_name}".($student->middle_name ? ' '.mb_substr($student->middle_name, 0, 1).'.' : '')) : '',
                    'sex' => $student?->sex === Sex::Male ? 'M' : ($student?->sex === Sex::Female ? 'F' : ''),
                    'course' => trim(($e->program?->code ?? $e->gradeLevel?->name).' - '.$year, ' -'),
                    'status' => (string) $student?->entry_status?->getLabel(),
                ];
            })
            ->sortBy([['school', 'asc'], ['name', 'asc']])->values()->all();
    }

    /** The major of the enrollment's curriculum, else of its course. */
    private static function major(Enrollment $enrollment): string
    {
        return mb_strtoupper(trim((string) ($enrollment->curriculum?->major ?: $enrollment->program?->major)));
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
