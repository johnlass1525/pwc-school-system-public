<?php

namespace App\Modules\Registrar\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\ClassComponent;
use App\Modules\Registrar\Enums\ClassSchedule as ClassScheduleEnum;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Creates and checks class schedules. A schedule may not overlap (same semester, a shared day,
 * overlapping time) another schedule of the same section, room or instructor. College subjects
 * placed in different terms of the semester (1st vs 2nd Term) never clash.
 */
class ClassScheduleService
{
    /**
     * @param  array<string, mixed>  $data  term_id, section_id, subject_id, component, days[], time_from, time_to, room_id?, instructor_id?, ...
     *
     * @throws ValidationException
     */
    public function save(array $data, ?ClassSchedule $schedule = null): ClassSchedule
    {
        $data = $this->normalize($data);
        $this->validate($data, $schedule);

        $schedule ??= new ClassSchedule;
        $schedule->fill(Arr::only($data, $schedule->getFillable()))->save(); // audited

        return $schedule;
    }

    /** Find or create a section by name for the semester's school year ("Select/enter new"), block or non-block. */
    public function sectionFor(Term $term, GradeLevel $level, ?Program $program, string $name, bool $isBlock = true, ?ClassScheduleEnum $class = null): Section
    {
        // Regular or Evening: the curriculum's class, else the course's (an Evening course has Evening sections).
        $class ??= $program?->class_schedule === ClassScheduleEnum::Evening ? ClassScheduleEnum::Evening : ClassScheduleEnum::Regular;

        return Section::query()->firstOrCreate(
            ['school_year_id' => $term->school_year_id, 'grade_level_id' => $level->id, 'name' => trim($name)],
            ['program_id' => $program?->id, 'capacity' => 40, 'is_block' => $isBlock, 'class_schedule' => $class],
        );
    }

    /**
     * A section used again in the term's school year (sections are kept per school year): itself when it belongs
     * there, else the one with the same name, year level and course there, else a new one like it (same type,
     * adviser and capacity).
     *
     * @return array{0: Section, 1: bool} the section, and whether it was created
     */
    public function sectionInYear(Section $section, Term $term): array
    {
        if ($section->school_year_id === $term->school_year_id) {
            return [$section, false];
        }

        $existing = Section::query()
            ->where('school_year_id', $term->school_year_id)
            ->where('grade_level_id', $section->grade_level_id)
            ->where('name', $section->name)
            ->where(fn ($q) => $q->whereNull('program_id')->orWhere('program_id', $section->program_id))
            ->first();
        if ($existing) {
            return [$existing, false];
        }

        return [Section::query()->create([
            'school_year_id' => $term->school_year_id,
            'grade_level_id' => $section->grade_level_id,
            'program_id' => $section->program_id,
            'name' => $section->name,
            'is_block' => $section->is_block,
            'class_schedule' => $section->class_schedule,
            'adviser_name' => $section->adviser_name,
            'capacity' => $section->capacity,
        ]), true];
    }

    /**
     * Sections of a year level (and course) from every school year, one per name: the term's school year's own
     * when it has one, else the latest. For the Class programs dropdown, so a section can be used again.
     *
     * @return Collection<int, Section> by name
     */
    public function reusableSections(Term $term, int $gradeLevelId, ?int $programId): Collection
    {
        return Section::query()->with('schoolYear')
            ->where('grade_level_id', $gradeLevelId)
            ->where(fn ($q) => $q->whereNull('program_id')->orWhere('program_id', $programId))
            ->get()
            ->groupBy(fn (Section $s) => mb_strtolower(trim($s->name)))
            ->map(fn (Collection $same) => $same->firstWhere('school_year_id', $term->school_year_id)
                ?? $same->sortByDesc(fn (Section $s) => $s->schoolYear?->starts_on?->timestamp ?? 0)->first())
            ->sortBy('name')
            ->values();
    }

    /**
     * How much of the curriculum's year level and semester the section's class program covers: subject codes
     * scheduled and still missing (a block section needs them all).
     *
     * @return array{scheduled: array<int, string>, missing: array<int, string>}
     */
    public function coverage(Section $section, Term $term, GradeLevel $level, ?Curriculum $curriculum): array
    {
        $lines = CurriculumSubject::query()->for($level, $term->type, $curriculum)->with('subject')->get();
        $scheduled = ClassSchedule::query()->where('term_id', $term->id)->where('section_id', $section->id)->pluck('subject_id')->unique();

        return [
            'scheduled' => $lines->filter(fn (CurriculumSubject $l) => $scheduled->contains($l->subject_id))->map(fn ($l) => $l->subject->code)->values()->all(),
            'missing' => $lines->reject(fn (CurriculumSubject $l) => $scheduled->contains($l->subject_id))->map(fn ($l) => $l->subject->code)->values()->all(),
        ];
    }

    /**
     * Existing schedules that clash with the given slot, grouped by what they share.
     *
     * @return array{section: Collection, room: Collection, instructor: Collection}
     */
    public function conflicts(array $data, ?int $exceptId = null): array
    {
        $candidates = ClassSchedule::query()
            ->with(['subject', 'section', 'room', 'instructor'])
            ->where('term_id', $data['term_id'])
            ->where('time_from', '<', $data['time_to'])
            ->where('time_to', '>', $data['time_from'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(fn ($q) => $q
                ->where('section_id', $data['section_id'])
                ->when($this->roomChecked($data['room_id'] ?? null), fn ($q) => $q->orWhere('room_id', $data['room_id']))
                ->when($data['instructor_id'] ?? null, fn ($q, $who) => $q->orWhere('instructor_id', $who)))
            ->get()
            ->filter(fn (ClassSchedule $s): bool => self::sharesDayAndSubjectTerm(
                $s->days ?? [], $s->subject_term?->value,
                $data['days'], empty($data['subject_term']) ? null : (int) $data['subject_term'],
            ));

        return [
            'section' => $candidates->where('section_id', (int) $data['section_id'])->values(),
            'room' => $candidates->filter(fn ($s) => $this->roomChecked($data['room_id'] ?? null) && $s->room_id === (int) $data['room_id'])->values(),
            'instructor' => $candidates->filter(fn ($s) => ($data['instructor_id'] ?? null) && $s->instructor_id === (int) $data['instructor_id'])->values(),
        ];
    }

    /** Classes in separate parts of the semester can use the same days and times. */
    public static function sharesDayAndSubjectTerm(array $days, ?int $term, array $otherDays, ?int $otherTerm): bool
    {
        return ($term === null || $otherTerm === null || $term === $otherTerm)
            && array_intersect($days, $otherDays) !== [];
    }

    /**
     * The schedule a section already has for the subject this semester. A section holds one schedule per subject,
     * lecture and laboratory together, so a subject never shows several class times.
     */
    public function duplicate(array $data, ?int $exceptId = null): ?ClassSchedule
    {
        return ClassSchedule::query()->with(['subject', 'section'])
            ->where('term_id', $data['term_id'])
            ->where('section_id', $data['section_id'])
            ->where('subject_id', $data['subject_id'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->first();
    }

    /** Rooms with "Check room conflict" off (e.g. a court or library) may hold several classes at once. */
    private function roomChecked(mixed $roomId): bool
    {
        return $roomId && (bool) Room::query()->whereKey($roomId)->value('check_conflict');
    }

    private function validate(array $data, ?ClassSchedule $schedule): void
    {
        $errors = [];

        if (($data['room_id'] ?? null) && (int) ($schedule?->room_id) !== (int) $data['room_id']
            && ! Room::query()->assignable()->whereKey($data['room_id'])->exists()) {
            $errors['room_id'] = 'This room is not available for subject assignment.';
        }

        // A newly set instructor must be able to teach the subject and have room in their load.
        if (($data['instructor_id'] ?? null) && (int) ($schedule?->instructor_id) !== (int) $data['instructor_id']
            && ($employee = Employee::query()->find($data['instructor_id']))
            && ($problem = app(FacultyLoadService::class)->problem($employee, $data, $schedule?->id))) {
            $errors['instructor_id'] = $problem;
        }

        if ($data['days'] === []) {
            $errors['days'] = 'Choose at least one day.';
        }
        if ($data['time_to'] <= $data['time_from']) {
            $errors['time_to'] = 'Time to must be later than time from.';
        }

        $section = Section::query()->find($data['section_id']);
        $term = Term::query()->find($data['term_id']);
        if ($section && $term && $section->school_year_id !== $term->school_year_id) {
            $errors['section_id'] = 'The section belongs to a different school year.';
        }

        if ($existing = $this->duplicate($data, $schedule?->id)) {
            $errors['subject_id'] = sprintf('%s already has a schedule in %s this semester (%s). Edit that schedule instead of adding another.',
                $existing->subject->code, $existing->section->name, $existing->schedule_text);
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $describe = fn (ClassSchedule $s) => "{$s->subject->code} {$s->section->name} {$s->schedule_text}";
        $conflicts = $this->conflicts($data, $schedule?->id);

        foreach (['section' => 'time_from', 'room' => 'room_id', 'instructor' => 'instructor_id'] as $kind => $field) {
            if ($conflicts[$kind]->isNotEmpty()) {
                $what = match ($kind) {
                    'section' => 'The section already has a class then',
                    'room' => 'The room is already used then',
                    'instructor' => 'The instructor already teaches then',
                };
                $errors[$field] = "{$what}: ".$conflicts[$kind]->map($describe)->implode('; ').'.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function normalize(array $data): array
    {
        $order = array_keys(ClassSchedule::DAYS);
        $data['days'] = array_values(array_intersect($order, array_map('strtoupper', (array) ($data['days'] ?? []))));
        $data['time_from'] = Carbon::parse($data['time_from'])->format('H:i:s');
        $data['time_to'] = Carbon::parse($data['time_to'])->format('H:i:s');

        // Lecture and laboratory are one class schedule (e.g. TTHSAT 7:05PM-9:05PM for a 2/1 subject); no Lec/Lab choice.
        $data['component'] = ClassComponent::Lec->value;

        foreach (['subject_term', 'offering_type'] as $enumField) {
            if (($data[$enumField] ?? null) instanceof \BackedEnum) {
                $data[$enumField] = $data[$enumField]->value;
            }
        }
        foreach (['room_id', 'instructor_id', 'subject_term', 'curriculum_id'] as $nullable) {
            $data[$nullable] = filled($data[$nullable] ?? null) ? $data[$nullable] : null;
        }

        return $data;
    }
}
