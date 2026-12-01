<?php

namespace App\Modules\Registrar\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\ClassComponent;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Faculty teaching load: the subjects a faculty member can teach, their maximum load in units,
 * and the classes (class schedules) they handle in a semester.
 *
 * Units: a class counts its component's units once per subject + section (Lec = lec units,
 * Lab = lab units), so handling both Lec and Lab of a 2/1 subject is 3 units, however many
 * meetings it has.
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
            ->sortBy(fn (ClassSchedule $s) => [$s->subject->code, $s->section->name, $s->component->value])
            ->values();
    }

    /** Units of one Lec/Lab part of a subject. */
    public static function componentUnits(Subject $subject, ClassComponent $component): float
    {
        return (float) ($component === ClassComponent::Lab ? $subject->lab_units : $subject->lec_units);
    }

    /** Total units handled in the semester (each subject + section + component counted once). */
    public function load(Employee $employee, Term $term, ?int $exceptScheduleId = null): float
    {
        return $this->schedules($employee, $term)
            ->reject(fn (ClassSchedule $s) => $s->id === $exceptScheduleId)
            ->unique(fn (ClassSchedule $s) => "{$s->subject_id}|{$s->section_id}|{$s->component->value}")
            ->sum(fn (ClassSchedule $s) => self::componentUnits($s->subject, $s->component));
    }

    /**
     * Why this faculty member can't take the class, or null. Used by ClassScheduleService whenever
     * an instructor is set on a schedule.
     *
     * @param  array<string, mixed>  $data  term_id, subject_id, section_id, component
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
            $component = $data['component'] instanceof ClassComponent ? $data['component'] : ClassComponent::from($data['component']);
            $already = $this->schedules($employee, $term)
                ->reject(fn (ClassSchedule $s) => $s->id === $exceptScheduleId)
                ->contains(fn (ClassSchedule $s) => $s->subject_id === $subject->id && $s->section_id === (int) $data['section_id'] && $s->component === $component);
            $after = $this->load($employee, $term, $exceptScheduleId) + ($already ? 0 : self::componentUnits($subject, $component));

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
            ...$schedule->only(['term_id', 'section_id', 'subject_id', 'curriculum_id', 'days', 'time_from', 'time_to', 'room_id', 'is_requested']),
            'component' => $schedule->component->value,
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
