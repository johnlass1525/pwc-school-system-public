<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\Sex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Counts for Enrollment > Statistics (old system's STATISTICS menu): enrollees, enrollment comparison, subjects,
 * subjects schedule and rooms, for a school year and (optionally) one semester.
 */
class EnrollmentStatisticsService
{
    /** @return Collection<int, int> term ids of the school year (one semester when given) */
    public function termIds(int $schoolYearId, ?TermType $semester = null): Collection
    {
        return Term::query()->where('school_year_id', $schoolYearId)->when($semester, fn ($q) => $q->where('type', $semester))->pluck('id');
    }

    /** @return Collection<int, Enrollment> enrolled (not withdrawn) in those terms */
    private function enrolledIn(Collection $termIds): Collection
    {
        return Enrollment::query()->with(['student', 'gradeLevel', 'program', 'term'])
            ->whereIn('term_id', $termIds)
            ->where('status', EnrollmentStatus::Enrolled)
            ->get();
    }

    /** New = first enrollment in the school; old = enrolled in an earlier term (by school year start, then semester). */
    private function isOld(Enrollment $enrollment): bool
    {
        $order = fn (Term $t) => [$t->schoolYear?->starts_on?->format('Y-m-d'), array_search($t->type, TermType::cases(), true)];
        $current = $order($enrollment->term);

        return Enrollment::query()->with('term.schoolYear')->where('student_id', $enrollment->student_id)->whereKeyNot($enrollment->id)->get()
            ->contains(fn (Enrollment $other) => $order($other->term) < $current);
    }

    /** @return array{total: int, male: int, female: int, new: int, old: int, block: int, irregular: int} */
    private function counts(Collection $enrollments): array
    {
        $old = $enrollments->filter(fn (Enrollment $e) => $this->isOld($e))->count();

        return [
            'total' => $enrollments->count(),
            'male' => $enrollments->filter(fn (Enrollment $e) => $e->student?->sex === Sex::Male)->count(),
            'female' => $enrollments->filter(fn (Enrollment $e) => $e->student?->sex === Sex::Female)->count(),
            'new' => $enrollments->count() - $old,
            'old' => $old,
            'block' => $enrollments->where('load_type', LoadType::Block)->count(),
            'irregular' => $enrollments->where('load_type', LoadType::Irregular)->count(),
        ];
    }

    /**
     * Enrollees: totals, by department, and by how they entered the school (Admission entry status).
     *
     * @return array{totals: array<string, int>, departments: array<string, array<string, int>>, entry: array<string, int>}
     */
    public function enrollees(int $schoolYearId, ?TermType $semester = null): array
    {
        $enrollments = $this->enrolledIn($this->termIds($schoolYearId, $semester));

        return [
            'totals' => $this->counts($enrollments),
            'departments' => $enrollments->sortBy(fn (Enrollment $e) => $e->gradeLevel?->sort_order)
                ->groupBy(fn (Enrollment $e) => (string) $e->gradeLevel?->department->getLabel())
                ->map(fn (Collection $group) => $this->counts($group))->all(),
            'entry' => $enrollments->groupBy(fn (Enrollment $e) => $e->student?->entry_status?->getLabel() ?? 'Not set')
                ->map->count()->sortDesc()->all(),
        ];
    }

    /**
     * Enrollment comparison: enrollees per year level and course in two school years / semesters.
     *
     * @return array{rows: array<int, array{level: string, course: string, first: int, second: int, change: int, percent: ?float}>, first: int, second: int}
     */
    public function comparison(int $firstYearId, ?TermType $firstSemester, int $secondYearId, ?TermType $secondSemester): array
    {
        $key = fn (Enrollment $e) => $e->grade_level_id.'|'.$e->program_id;
        $first = $this->enrolledIn($this->termIds($firstYearId, $firstSemester))->groupBy($key);
        $second = $this->enrolledIn($this->termIds($secondYearId, $secondSemester))->groupBy($key);

        $rows = $first->keys()->merge($second->keys())->unique()
            ->map(function (string $k) use ($first, $second) {
                $sample = ($first[$k] ?? $second[$k])->first();
                $a = count($first[$k] ?? []);
                $b = count($second[$k] ?? []);

                return [
                    'sort' => [$sample->gradeLevel?->sort_order, $sample->program?->code],
                    'level' => (string) $sample->gradeLevel?->name,
                    'course' => (string) $sample->program?->code,
                    'first' => $a,
                    'second' => $b,
                    'change' => $b - $a,
                    'percent' => $a > 0 ? round(($b - $a) / $a * 100, 1) : null,
                ];
            })
            ->sortBy('sort')->map(fn (array $r) => collect($r)->except('sort')->all())->values()->all();

        return ['rows' => $rows, 'first' => $first->flatten()->count(), 'second' => $second->flatten()->count()];
    }

    /** @return Builder<EnrollmentSubject> subjects of enrolled students in those terms */
    private function lines(Collection $termIds): Builder
    {
        return EnrollmentSubject::query()->with(['subject', 'enrollment', 'section'])
            ->whereHas('enrollment', fn (Builder $e) => $e->whereIn('term_id', $termIds)->where('status', EnrollmentStatus::Enrolled));
    }

    private static function isDropped(EnrollmentSubject $line): bool
    {
        return in_array($line->remark, SubjectRemark::dropped(), true);
    }

    /**
     * Subjects: students carrying each subject, dropped / withdrawn, sections offering it, and the subject's class
     * size limits (below the minimum or over the maximum is flagged).
     *
     * @return array<int, array{code: string, name: string, students: int, dropped: int, sections: int, min: ?int, max: ?int, flag: ?string}>
     */
    public function subjects(int $schoolYearId, ?TermType $semester = null): array
    {
        $termIds = $this->termIds($schoolYearId, $semester);
        $sections = ClassSchedule::query()->whereIn('term_id', $termIds)->get(['subject_id', 'section_id'])
            ->groupBy('subject_id')->map(fn (Collection $s) => $s->pluck('section_id')->unique()->count());

        return $this->lines($termIds)->get()->groupBy('subject_id')
            ->map(function (Collection $lines, int $subjectId) use ($sections) {
                $subject = $lines->first()->subject;
                $students = $lines->reject(fn ($l) => self::isDropped($l))->count();
                $min = $subject->min_students ? (int) $subject->min_students : null;
                $max = $subject->max_students ? (int) $subject->max_students : null;

                return [
                    'code' => $subject->code, 'name' => $subject->name, 'students' => $students,
                    'dropped' => $lines->filter(fn ($l) => self::isDropped($l))->count(),
                    'sections' => (int) ($sections[$subjectId] ?? 0), 'min' => $min, 'max' => $max,
                    'flag' => match (true) {
                        $min !== null && $students < $min => 'Below minimum',
                        $max !== null && $students > $max => 'Over maximum',
                        default => null,
                    },
                ];
            })
            ->sortBy('code')->values()->all();
    }

    /**
     * Subjects schedule: every class (section and subject) with its schedule, room, instructor and the number of
     * students taking it there against the section's capacity.
     *
     * @return array<int, array{section: string, code: string, name: string, schedule: string, room: string, instructor: string, students: int, capacity: int}>
     */
    public function subjectSchedules(int $schoolYearId, ?TermType $semester = null): array
    {
        $termIds = $this->termIds($schoolYearId, $semester);
        $taking = $this->lines($termIds)->get()->reject(fn ($l) => self::isDropped($l))
            ->groupBy(fn (EnrollmentSubject $l) => $l->effectiveSectionId().'|'.$l->subject_id)->map->count();

        return ClassSchedule::query()->with(['section', 'subject', 'room', 'instructor'])->whereIn('term_id', $termIds)->get()
            ->sortBy(fn (ClassSchedule $s) => [$s->section->name, $s->subject->code])
            ->map(fn (ClassSchedule $s) => [
                'section' => $s->section->name, 'code' => $s->subject->code, 'name' => $s->subject->name,
                'schedule' => $s->schedule_text, 'room' => $s->room?->code ?? 'TBA', 'instructor' => $s->instructor?->full_name ?? 'TBA',
                'students' => (int) ($taking[$s->section_id.'|'.$s->subject_id] ?? 0), 'capacity' => (int) $s->section->capacity,
            ])->values()->all();
    }

    /**
     * Rooms: classes held in each room, hours a week, days used and capacity (rooms with no class included).
     *
     * @return array<int, array{room: string, building: string, type: string, classes: int, hours: float, days: string, capacity: ?int}>
     */
    public function rooms(int $schoolYearId, ?TermType $semester = null): array
    {
        $schedules = ClassSchedule::query()->whereIn('term_id', $this->termIds($schoolYearId, $semester))->whereNotNull('room_id')->get()->groupBy('room_id');

        return Room::query()->assignable()->orderBy('building')->orderBy('code')->get()
            ->map(function (Room $room) use ($schedules) {
                $classes = $schedules[$room->id] ?? collect();
                $hours = $classes->sum(fn (ClassSchedule $s) => count($s->days ?? [])
                    * Carbon::parse($s->time_from)->diffInMinutes(Carbon::parse($s->time_to)) / 60);

                return [
                    'room' => $room->code, 'building' => (string) $room->building, 'type' => (string) $room->type?->getLabel(),
                    'classes' => $classes->count(), 'hours' => round($hours, 1),
                    'days' => ClassSchedule::formatDays($classes->flatMap(fn ($s) => $s->days ?? [])->unique()->all()) ?: '-',
                    'capacity' => $room->capacity ? (int) $room->capacity : null,
                ];
            })
            ->sortByDesc('hours')->values()->all();
    }
}
