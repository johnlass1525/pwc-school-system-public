<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Collection;

class ClassScheduleChecks
{
    /** @return array<int, list<string>> Findings by class schedule ID */
    public function missingRooms(Term $term): array
    {
        $findings = [];

        foreach (ClassSchedule::query()->where('term_id', $term->id)->with('room')->get() as $schedule) {
            $issue = match (true) {
                $schedule->room_id === null => 'No room assigned (TBA)',
                $schedule->room === null => 'Room record missing',
                $schedule->room->trashed() => 'Assigned room is archived',
                default => null,
            };
            if ($issue !== null) {
                $findings[$schedule->id][] = $issue;
            }
        }

        return $findings;
    }

    /** @return array<int, list<string>> Findings by class schedule ID */
    public function classProgram(Term $term): array
    {
        $schedules = ClassSchedule::query()->where('term_id', $term->id)->with(['section', 'subject'])->get();
        $findings = [];

        foreach ($schedules as $schedule) {
            if ($schedule->section === null || $schedule->section->trashed()) {
                $findings[$schedule->id][] = 'Section is missing or archived';
            } elseif ($schedule->section->school_year_id !== $term->school_year_id) {
                $findings[$schedule->id][] = 'Section belongs to a different school year';
            }
            if ($schedule->subject === null || $schedule->subject->trashed()) {
                $findings[$schedule->id][] = 'Subject is missing or archived';
            }
            $days = $this->validDays($schedule);
            if ($days === [] || count($days) !== count((array) $schedule->days)) {
                $findings[$schedule->id][] = 'Meeting days are missing or invalid';
            }
            if ($this->interval($schedule) === null) {
                $findings[$schedule->id][] = 'Meeting time is missing or invalid';
            }
        }

        // Imported schedules can still have separate lecture and laboratory meetings.
        foreach ($schedules->groupBy(fn (ClassSchedule $schedule): string => implode(':', [
            $schedule->section_id, $schedule->subject_id, $schedule->getRawOriginal('component'),
        ])) as $group) {
            if ($group->count() > 1) {
                foreach ($group as $schedule) {
                    $findings[$schedule->id][] = 'Duplicate schedule for the section, subject and component';
                }
            }
        }

        $this->addClashes($findings, $schedules->groupBy('section_id'), 'Section');
        $this->addClashes($findings, $schedules->whereNotNull('instructor_id')->groupBy('instructor_id'), 'Instructor');

        return $findings;
    }

    /** @return array<int, list<string>> Findings by class schedule ID */
    public function roomAssignments(Term $term): array
    {
        $schedules = ClassSchedule::query()->where('term_id', $term->id)->whereNotNull('room_id')->with(['room', 'section', 'subject'])->get();
        $findings = [];

        foreach ($schedules as $schedule) {
            $room = $schedule->room;
            if ($room === null || $room->trashed() || ! $room->is_active || ! $room->for_subject_assignment) {
                $findings[$schedule->id][] = 'Room is unavailable for class assignments';
            }
        }

        $this->addClashes($findings, $schedules->filter(fn (ClassSchedule $schedule): bool => $schedule->room !== null
            && ! $schedule->room->trashed() && $schedule->room->check_conflict)->groupBy('room_id'), 'Room');

        return $findings;
    }

    /**
     * @param  array<int, list<string>>  $findings
     * @param  Collection<int, Collection<int, ClassSchedule>>  $groups
     */
    private function addClashes(array &$findings, Collection $groups, string $kind): void
    {
        foreach ($groups as $group) {
            $meetings = $group->map(function (ClassSchedule $schedule): ?array {
                $interval = $this->interval($schedule);
                $days = $this->validDays($schedule);
                $subjectTerm = $schedule->getRawOriginal('subject_term');

                return $interval === null || $days === [] ? null : [
                    'schedule' => $schedule,
                    'days' => $days,
                    'term' => $subjectTerm === null ? null : (int) $subjectTerm,
                    ...$interval,
                ];
            })->filter()->sortBy('start')->values();
            $count = $meetings->count();

            for ($index = 0; $index < $count; $index++) {
                $meeting = $meetings[$index];
                for ($nextIndex = $index + 1; $nextIndex < $count; $nextIndex++) {
                    $other = $meetings[$nextIndex];
                    if ($other['start'] >= $meeting['end']) {
                        break;
                    }
                    $first = $meeting['schedule'];
                    $second = $other['schedule'];
                    if (ClassScheduleService::sharesDayAndSubjectTerm(
                        $meeting['days'], $meeting['term'], $other['days'], $other['term'],
                    )) {
                        $findings[$first->id][] = $this->clashDescription($kind, $second);
                        $findings[$second->id][] = $this->clashDescription($kind, $first);
                    }
                }
            }
        }
    }

    /** @return list<string> */
    private function validDays(ClassSchedule $schedule): array
    {
        return array_values(array_filter((array) $schedule->days, fn (mixed $day): bool => is_string($day) && isset(ClassSchedule::DAYS[$day])));
    }

    private function clashDescription(string $kind, ClassSchedule $other): string
    {
        $class = $other->subject?->code ?? 'Unknown subject';
        $section = $other->section?->name ?? 'Unknown section';

        return "{$kind} time conflict with {$class} ({$section}, schedule #{$other->id})";
    }

    /** @return array{start: string, end: string}|null */
    private function interval(ClassSchedule $schedule): ?array
    {
        $start = $this->normalizedTime($schedule->time_from);
        $end = $this->normalizedTime($schedule->time_to);

        return $start !== null && $end !== null && $start < $end ? ['start' => $start, 'end' => $end] : null;
    }

    private function normalizedTime(?string $time): ?string
    {
        if (preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?\z/', $time ?? '') !== 1) {
            return null;
        }

        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
