@php
    $room = $this->room();
    $week = $room ? $this->week() : [];
    $reservations = $room ? $this->reservations() : collect();
    $time = fn ($t) => \App\Modules\Registrar\Models\ClassSchedule::formatTime($t);
@endphp

<x-filament-panels::page>
    <style>
        .rs-week { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .5rem; }
        .rs-day { border: 1px solid rgb(156 163 175 / .45); border-radius: .5rem; min-height: 6rem; }
        .rs-day h4 { font-weight: 700; font-size: .8rem; text-align: center; padding: .35rem; border-bottom: 1px solid rgb(156 163 175 / .45); }
        .rs-class { margin: .35rem; padding: .35rem .45rem; border-radius: .4rem; background: rgb(var(--primary-500, 59 130 246) / .12); font-size: .75rem; line-height: 1.3; }
        .rs-class b { display: block; }
        .rs-muted { opacity: .6; font-size: .75rem; text-align: center; padding: .5rem; }
        .rs-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
        .rs-table th, .rs-table td { text-align: left; padding: .35rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .35); }
        @media (max-width: 1024px) { .rs-week { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>

    {{ $this->form }}

    @if (! $room)
        <x-filament::section><p class="rs-muted">Choose a room to see its schedule.</p></x-filament::section>
    @else
        <x-filament::section :heading="$room->label" :description="$this->term()?->name ?? 'No such semester'">
            <div class="rs-week">
                @foreach ($week as $day => $classes)
                    <div class="rs-day">
                        <h4>{{ \App\Modules\Registrar\Models\ClassSchedule::DAYS[$day] }}</h4>
                        @forelse ($classes as $class)
                            <div class="rs-class">
                                <b>{{ $time($class->time_from) }} - {{ $time($class->time_to) }}</b>
                                {{ $class->subject?->code }} · {{ $class->section?->name }}<br>
                                <span style="opacity: .75">{{ $class->instructor?->full_name ?? 'TBA' }}</span>
                            </div>
                        @empty
                            <p class="rs-muted">Free</p>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Upcoming reservations">
            @if ($reservations->isEmpty())
                <p class="rs-muted">No upcoming reservations.</p>
            @else
                <table class="rs-table">
                    <thead><tr><th>Date</th><th>Time</th><th>Activity</th><th>Requested by</th><th>Reserved by</th></tr></thead>
                    <tbody>
                        @foreach ($reservations as $reservation)
                            <tr>
                                <td>{{ $reservation->reserved_on->format('D, M j, Y') }}</td>
                                <td>{{ $time($reservation->time_from) }} - {{ $time($reservation->time_to) }}</td>
                                <td>{{ $reservation->activity }}</td>
                                <td>{{ $reservation->requested_by ?? '-' }}</td>
                                <td>{{ $reservation->reserver?->name ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
