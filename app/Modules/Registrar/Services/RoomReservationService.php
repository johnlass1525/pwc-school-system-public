<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\RoomReservation;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Reserve Room (for Activity): a room for an activity on a date and time, refused when the room already has a class
 * that day and time (the class program of the semester the date falls in) or another reservation. Rooms with "Check
 * room conflict" off (e.g. a court) may be shared.
 */
class RoomReservationService
{
    /** Carbon ISO day of week => class program day code. */
    private const DAY_CODES = [1 => 'M', 2 => 'T', 3 => 'W', 4 => 'TH', 5 => 'F', 6 => 'SAT', 7 => 'S'];

    /**
     * @param  array{room_id: int|string, reserved_on: string, time_from: string, time_to: string, activity: string, requested_by?: string|null, remarks?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function save(array $data, ?RoomReservation $reservation = null): RoomReservation
    {
        $data['time_from'] = substr((string) $data['time_from'], 0, 5);
        $data['time_to'] = substr((string) $data['time_to'], 0, 5);
        if ($data['time_to'] <= $data['time_from']) {
            throw ValidationException::withMessages(['time_to' => 'The end time must be after the start time.']);
        }
        $room = Room::query()->findOrFail($data['room_id']);
        if (! $room->is_active) {
            throw ValidationException::withMessages(['room_id' => 'This room is not active.']);
        }
        if ($room->check_conflict) {
            $clash = $this->conflicts($room, $data['reserved_on'], $data['time_from'], $data['time_to'], $reservation?->id);
            if ($clash !== []) {
                throw ValidationException::withMessages(['time_from' => 'The room is already used then: '.implode('; ', $clash).'.']);
            }
        }

        $reservation ??= new RoomReservation(['status' => RoomReservation::RESERVED, 'reserved_by' => auth()->id()]);
        $reservation->fill(collect($data)->only(['room_id', 'reserved_on', 'time_from', 'time_to', 'activity', 'requested_by', 'remarks'])->all())->save(); // audited

        return $reservation;
    }

    public function cancel(RoomReservation $reservation): void
    {
        $reservation->update(['status' => RoomReservation::CANCELLED]);
    }

    /** @return list<string> classes and reservations of the room that overlap the date and time */
    public function conflicts(Room $room, string $date, string $from, string $to, ?int $exceptId = null): array
    {
        $classes = $this->classesOn($room, $date)
            ->filter(fn (ClassSchedule $s) => substr((string) $s->time_from, 0, 5) < $to && substr((string) $s->time_to, 0, 5) > $from)
            ->map(fn (ClassSchedule $s) => "{$s->subject?->code} {$s->section?->name} ({$s->schedule_text})");
        $reservations = RoomReservation::query()->active()->where('room_id', $room->id)->whereDate('reserved_on', $date)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where('time_from', '<', $to)->where('time_to', '>', $from)->get()
            ->map(fn (RoomReservation $r) => "{$r->activity} ({$r->whenText()})");

        return [...$classes->values()->all(), ...$reservations->values()->all()];
    }

    /** @return Collection<int, ClassSchedule> the room's classes on the date's weekday in the semester the date falls in (else the current one) */
    public function classesOn(Room $room, string $date): Collection
    {
        $day = Carbon::parse($date);
        $termIds = Term::query()->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)->pluck('id');
        if ($termIds->isEmpty()) {
            // Semesters without start / end dates: the current semester's class program applies.
            $termIds = collect([Term::current()?->id])->filter();
        }

        return ClassSchedule::query()->with(['subject', 'section'])->where('room_id', $room->id)->whereIn('term_id', $termIds)->get()
            ->filter(fn (ClassSchedule $s) => in_array(self::DAY_CODES[$day->dayOfWeekIso], $s->days ?? [], true))->values();
    }
}
