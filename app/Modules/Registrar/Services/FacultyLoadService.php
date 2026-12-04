<?php

namespace App\Modules\Registrar\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\ClassSubstitution;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Faculty teaching load: the subjects a faculty member can teach, their maximum load in units,
 * and the classes (class schedules) they handle in a semester.
 *
 * Units: a class counts the subject's units (lecture + laboratory) once per subject + section,
 * so a 2/1 subject is 3 units.
 */
class FacultyLoadService
{
    /**
     * Replace the can-teach list and the maximum load. Logged in the audit log.
     *
     * @param  array<int, int|string>  $subjectIds
     */
    public function setSubjects(Employee $employee, array $subjectIds, mixed $maxLoad): void
    {
        $ids = collect($subjectIds)->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (count($ids) !== Subject::query()->whereIn('id', $ids)->count()) {
            throw ValidationException::withMessages(['subject_ids' => 'Unknown subject in the list.']);
        }
        $max = filled($maxLoad) ? round((float) $maxLoad, 1) : null;
        if ($max !== null && ($max <= 0 || $max > 99)) {
            throw ValidationException::withMessages(['max_load_units' => 'Maximum load must be between 0.5 and 99 units.']);
        }

        DB::transaction(function () use ($employee, $ids, $max) {
            $employee->auditSync('teachableSubjects', $ids);
            $employee->update(['max_load_units' => $max]); // audited
        });
    }

    /** @return Collection<int, Subject> sorted by group then code */
    public function canTeach(Employee $employee): Collection
    {
        return $employee->teachableSubjects()->get()->sortBy(fn (Subject $s) => [$s->subject_group ?? 'zzz', $s->code])->values();
    }

    /** @return Collection<int, ClassSchedule> the classes the faculty member has in the semester */
    public function schedules(Employee $employee, Term $term): Collection
    {
        return ClassSchedule::query()
            ->with(['subject', 'section', 'room'])
            ->where('instructor_id', $employee->id)
            ->where('term_id', $term->id)
            ->orderBy('time_from')
            ->get()
            ->sortBy(fn (ClassSchedule $s) => [$s->subject->code, $s->section->name])
            ->values();
    }

    /** Units of a subject's class: lecture and laboratory together. */
    public static function classUnits(Subject $subject): float
    {
        return (float) $subject->lec_units + (float) $subject->lab_units;
    }

    /** Total units handled in the semester (each subject + section counted once). */
    public function load(Employee $employee, Term $term, ?int $exceptScheduleId = null): float
    {
        return $this->schedules($employee, $term)
            ->reject(fn (ClassSchedule $s) => $s->id === $exceptScheduleId)
            ->unique(fn (ClassSchedule $s) => "{$s->subject_id}|{$s->section_id}")
            ->sum(fn (ClassSchedule $s) => self::classUnits($s->subject));
    }

    /**
     * Why this faculty member can't take the class, or null. Used by ClassScheduleService whenever
     * an instructor is set on a schedule.
     *
     * @param  array<string, mixed>  $data  term_id, subject_id, section_id
     */
    public function problem(Employee $employee, array $data, ?int $exceptScheduleId = null): ?string
    {
        $subject = Subject::query()->find($data['subject_id']);
        $term = Term::query()->find($data['term_id']);
        if (! $subject || ! $term) {
            return null;
        }

        // Without a list yet, anyone may be assigned; once the list exists it is enforced.
        $list = $employee->teachableSubjects()->pluck('subjects.id');
        if ($list->isNotEmpty() && ! $list->contains($subject->id)) {
            return "{$employee->full_name} is not set to teach {$subject->code}. Add it under Subjects faculty can teach.";
        }

        if ($employee->max_load_units !== null) {
            $already = $this->schedules($employee, $term)
                ->reject(fn (ClassSchedule $s) => $s->id === $exceptScheduleId)
                ->contains(fn (ClassSchedule $s) => $s->subject_id === $subject->id && $s->section_id === (int) $data['section_id']);
            $after = $this->load($employee, $term, $exceptScheduleId) + ($already ? 0 : self::classUnits($subject));

            if ($after > (float) $employee->max_load_units) {
                return sprintf('%s would have %.1f units, over the maximum load of %.1f.', $employee->full_name, $after, $employee->max_load_units);
            }
        }

        return null;
    }

    /** Give a class to the faculty member (all checks of ClassScheduleService apply, incl. time conflicts). */
    public function assign(Employee $employee, ClassSchedule $schedule): ClassSchedule
    {
        if ($schedule->instructor_id && $schedule->instructor_id !== $employee->id) {
            throw ValidationException::withMessages(['schedule_id' => 'That class already has an instructor.']);
        }

        return app(ClassScheduleService::class)->save([
            ...$schedule->only(['term_id', 'section_id', 'subject_id', 'curriculum_id', 'days', 'time_from', 'time_to', 'room_id']),
            'is_requested' => (bool) $schedule->is_requested,
            'subject_term' => $schedule->subject_term?->value,
            'offering_type' => $schedule->offering_type->value,
            'instructor_id' => $employee->id,
        ], $schedule);
    }

    public function unassign(ClassSchedule $schedule): void
    {
        $schedule->update(['instructor_id' => null]); // audited
    }

    /** @return Collection<int, ClassSchedule> classes of the semester without an instructor that this faculty member can teach */
    public function openClasses(Employee $employee, Term $term): Collection
    {
        $list = $employee->teachableSubjects()->pluck('subjects.id');

        return ClassSchedule::query()
            ->with(['subject', 'section', 'room'])
            ->where('term_id', $term->id)
            ->whereNull('instructor_id')
            ->when($list->isNotEmpty(), fn ($query) => $query->whereIn('subject_id', $list))
            ->get()
            ->sortBy(fn (ClassSchedule $s) => [$s->subject->code, $s->section->name, $s->component->value])
            ->values();
    }

    /**
     * Faculty for a semester: active employees with a list of subjects they can teach or a class that semester.
     *
     * @return Collection<int, Employee> by name
     */
    public function faculty(Term $term): Collection
    {
        return Employee::query()->active()->with(['department', 'position'])
            ->where(fn ($q) => $q->whereHas('teachableSubjects')
                ->orWhereIn('id', ClassSchedule::query()->where('term_id', $term->id)->whereNotNull('instructor_id')->select('instructor_id')))
            ->get()
            ->sortBy(fn (Employee $e) => $e->full_name)
            ->values();
    }

    /**
     * Summary of faculty load: each faculty member's classes, units handled, maximum and standing.
     *
     * @return array<int, array{employee: Employee, classes: int, units: float, max: ?float, status: string}>
     */
    public function summary(Term $term): array
    {
        return $this->faculty($term)->map(function (Employee $employee) use ($term) {
            $units = $this->load($employee, $term);
            $max = $employee->max_load_units !== null ? (float) $employee->max_load_units : null;

            return [
                'employee' => $employee,
                'classes' => $this->schedules($employee, $term)->unique(fn (ClassSchedule $s) => "{$s->subject_id}|{$s->section_id}")->count(),
                'units' => $units,
                'max' => $max,
                'status' => match (true) {
                    $units <= 0 => 'No load',
                    $max === null => 'No maximum set',
                    $units > $max => 'Overload',
                    $units === $max => 'Full load',
                    default => 'Underload',
                },
            ];
        })->all();
    }

    /**
     * Plotted load: the faculty member's classes by day of the week, in time order, for a timetable.
     *
     * @return array<string, array<int, ClassSchedule>> day code (M, T, W, TH, F, SAT, S) => classes
     */
    public function plot(Employee $employee, Term $term): array
    {
        $schedules = $this->schedules($employee, $term)->sortBy('time_from');

        return collect(array_keys(ClassSchedule::DAYS))
            ->mapWithKeys(fn (string $day) => [$day => $schedules->filter(fn (ClassSchedule $s) => in_array($day, $s->days ?? [], true))->values()->all()])
            ->all();
    }

    /**
     * Substitution: another faculty member handles a class for a period. The substitute must not be its instructor,
     * may teach the subject (when they have a list), and has no class of their own at that time.
     *
     * @throws ValidationException
     */
    public function substitute(ClassSchedule $class, Employee $substitute, string $startsOn, string $endsOn, string $reason): ClassSubstitution
    {
        $reason = trim($reason);
        $errors = [];
        if ($substitute->id === $class->instructor_id) {
            $errors['substitute_id'] = 'The substitute is already the instructor of this class.';
        }
        if ($endsOn < $startsOn) {
            $errors['ends_on'] = 'The end date must be on or after the start date.';
        }
        if (mb_strlen($reason) < 5) {
            $errors['reason'] = 'Give the reason (at least 5 characters).';
        }
        $list = $substitute->teachableSubjects()->pluck('subjects.id');
        if ($list->isNotEmpty() && ! $list->contains($class->subject_id)) {
            $errors['substitute_id'] = "{$substitute->full_name} is not set to teach {$class->subject->code}.";
        }
        $clash = ClassSchedule::query()->with('subject')->where('term_id', $class->term_id)->where('instructor_id', $substitute->id)
            ->whereKeyNot($class->id)->where('time_from', '<', $class->time_to)->where('time_to', '>', $class->time_from)->get()
            ->first(fn (ClassSchedule $s) => array_intersect($s->days ?? [], $class->days ?? []) !== []);
        if ($clash) {
            $errors['substitute_id'] = "{$substitute->full_name} has {$clash->subject->code} ({$clash->schedule_text}) at that time.";
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ClassSubstitution::query()->create([
            'class_schedule_id' => $class->id, 'substitute_id' => $substitute->id,
            'starts_on' => $startsOn, 'ends_on' => $endsOn, 'reason' => $reason, 'created_by' => auth()->id(),
        ]);
    }

    /** @return array<string, mixed> for the printed faculty load */
    public function report(Employee $employee, ?Term $term): array
    {
        $employee->loadMissing(['department', 'position']);

        return [
            'employee' => $employee,
            'term' => $term,
            'subjects' => $this->canTeach($employee),
            'schedules' => $term ? $this->schedules($employee, $term) : collect(),
            'load' => $term ? $this->load($employee, $term) : null,
        ];
    }
}
