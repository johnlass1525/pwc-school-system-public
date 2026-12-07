{{--
    Grades > Grade Sheets / Final Report: the class panel of the faculty portal's grade sheet (faculty::grade-class-details) and its styles,
    for a subject of a section. A class taught in parts (lecture and laboratory) lists every schedule and room.
    $schedules: Collection<ClassSchedule> with instructor and room; $section; $subject.
--}}
@once
<style>
    .faculty-grade-filters > .fi-section-header,
    .faculty-grade-roster .fi-ta-header { padding-block: .75rem; }

    .faculty-grade-class {
        overflow: hidden;
        border: 1px solid var(--gray-200);
        border-radius: .75rem;
        background: white;
        font-size: .875rem;
    }
    .faculty-grade-summary { display: grid; gap: .75rem 1.5rem; padding: .875rem 1rem; }
    .faculty-grade-summary dt, .faculty-grade-meta { font-size: .75rem; color: var(--gray-600); }
    .faculty-grade-summary dd:not(.faculty-grade-meta) { font-weight: 650; }
    .faculty-grade-schedule { display: grid; border-top: 1px solid var(--gray-200); text-align: center; }
    .faculty-grade-schedule dt, .faculty-grade-roster .fi-ta-header {
        background: var(--school-primary-50, var(--primary-50));
        color: var(--school-primary-900, var(--primary-900));
    }
    .faculty-grade-schedule dt { padding: .35rem .75rem; font-size: .75rem; font-weight: 650; }
    .faculty-grade-schedule dd { padding: .4rem .75rem; }
    .faculty-grade-roster .fi-ta-header-cell { white-space: nowrap; }
    .faculty-grade-roster .fi-ta-cell { border-inline-end: 1px solid var(--gray-200); }
    .faculty-grade-roster .fi-ta-cell:last-child { border-inline-end: 0; }

    @media (min-width: 640px) {
        .faculty-grade-summary { grid-template-columns: 1fr 1fr; }
        .faculty-grade-schedule { grid-template-columns: 1fr 1fr 1.5fr; }
        .faculty-grade-schedule > div + div { border-inline-start: 1px solid var(--gray-200); }
    }

    .dark .faculty-grade-class { background: var(--gray-900); }
    .dark .faculty-grade-class, .dark .faculty-grade-schedule,
    .dark .faculty-grade-schedule > div + div, .dark .faculty-grade-roster .fi-ta-cell { border-color: var(--gray-700); }
    .dark .faculty-grade-summary dt, .dark .faculty-grade-meta { color: var(--gray-400); }
    .dark .faculty-grade-schedule dt, .dark .faculty-grade-roster .fi-ta-header { background: var(--gray-800); color: var(--gray-100); }
</style>
@endonce
@php
    $first = $schedules->first();
    $instructor = $schedules->pluck('instructor')->filter()->first();
    $rooms = $schedules->pluck('room')->filter()->unique('id');
@endphp
<section class="faculty-grade-class" aria-label="Class details">
    <dl class="faculty-grade-summary">
        <div>
            <dt>Instructor</dt>
            <dd>{{ $instructor?->full_name ?? 'Not assigned' }}</dd>
            <dd class="faculty-grade-meta">{{ $instructor ? 'Employee ID '.$instructor->employee_no : 'Assign one on Class programs' }}</dd>
        </div>
        <div>
            <dt>Subject Title</dt>
            <dd>{{ $subject->name }}</dd>
            <dd class="faculty-grade-meta">{{ $subject->code }} · {{ $section->name }}</dd>
        </div>
    </dl>

    <dl class="faculty-grade-schedule">
        <div>
            <dt>Room Number</dt>
            <dd>{{ $rooms->pluck('code')->implode(', ') ?: 'TBA' }}</dd>
        </div>
        <div>
            <dt>Location</dt>
            <dd>{{ $rooms->map(fn ($room) => collect([$room->building, $room->floor])->filter()->implode(', '))->filter()->unique()->implode('; ') ?: 'TBA' }}</dd>
        </div>
        <div>
            <dt>Schedule</dt>
            <dd>
                {{ $schedules->map(fn ($class) => trim(($schedules->count() > 1 ? $class->component->getLabel().' ' : '').$class->schedule_text))->filter()->implode('; ') ?: 'TBA' }}@if ($first?->subject_term) · {{ $first->subject_term->getLabel() }}@endif
            </dd>
        </div>
    </dl>
</section>
