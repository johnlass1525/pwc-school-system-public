@php
    $enrollment = $this->enrollment();
    $schedule = $enrollment ? $this->schedule($enrollment) : null;
    $showInstructor = (bool) ($this->data['show_instructor'] ?? false);
    $units = fn ($u) => number_format((float) $u, 1);
@endphp

<x-filament-panels::page>
    <style>
        .ss-header { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: .4rem 2rem; font-size: .875rem; }
        .ss-header dl { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1.5rem; margin: 0; align-content: start; }
        .ss-header dt { opacity: .8; }
        .ss-header dd { font-weight: 700; margin: 0; }
        .ss-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
        .ss-table th { font-size: .72rem; font-weight: 700; text-transform: uppercase; padding: .45rem .6rem; border: 1px solid rgb(var(--gray-300, 209 213 219) / .8); text-align: center; }
        .ss-table td { padding: .35rem .6rem; border: 1px solid rgb(var(--gray-300, 209 213 219) / .8); }
        .ss-table .c { text-align: center; }
        .ss-total td { text-align: center; font-weight: 600; }
        .ss-muted { opacity: .65; font-size: .85rem; }
        @media (max-width: 768px) { .ss-header { grid-template-columns: 1fr; } }
    </style>

    {{ $this->form }}

    @if ($this->studentId && ! $enrollment)
        <x-filament::section>
            <p class="ss-muted">The student has no enrollment for this school year and term.</p>
        </x-filament::section>
    @elseif ($enrollment)
        <x-filament::section>
            <div class="ss-header">
                <dl>
                    <dt>Student Name :</dt><dd>{{ \App\Modules\Registrar\Filament\Pages\Reports\StudentSchedules::studentName($enrollment->student) }}</dd>
                    <dt>Course/Major :</dt><dd>{{ \App\Modules\Registrar\Filament\Pages\Reports\StudentSchedules::course($enrollment) }}</dd>
                </dl>
                <dl>
                    <dt>Year :</dt><dd>{{ \App\Modules\Registrar\Filament\Pages\Reports\StudentSchedules::year($enrollment) }}</dd>
                </dl>
            </div>
        </x-filament::section>

        <x-filament::section>
            <div style="overflow-x: auto">
                <table class="ss-table">
                    <thead>
                        <tr>
                            <th>Subject Code</th>
                            <th>Subject Title</th>
                            <th>Schedule</th>
                            <th>Section &amp; Room #</th>
                            @if ($showInstructor)<th>Instructor</th>@endif
                            <th>Lec. Units</th>
                            <th>Lab. Units</th>
                            <th>Units Taken</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($schedule['rows'] as $row)
                            <tr>
                                <td>{{ $row['code'] }}</td>
                                <td>{{ $row['title'] }}</td>
                                <td>{{ $row['schedule'] }}</td>
                                <td>{{ $row['section_room'] }}</td>
                                @if ($showInstructor)<td>{{ $row['instructor'] }}</td>@endif
                                <td class="c">{{ $units($row['lec']) }}</td>
                                <td class="c">{{ $units($row['lab']) }}</td>
                                <td class="c">{{ $units($row['units']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $showInstructor ? 8 : 7 }}" class="c ss-muted">No subjects on this enrollment.</td></tr>
                        @endforelse
                        <tr class="ss-total">
                            <td colspan="{{ $showInstructor ? 8 : 7 }}">TOTAL LOAD UNITS : {{ $units($schedule['total']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
