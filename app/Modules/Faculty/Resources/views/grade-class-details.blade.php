@use(App\Modules\Registrar\Enums\GradeSheetStatus)

<section class="faculty-grade-class" aria-label="Class details">
    <dl class="faculty-grade-summary">
        <div>
            <dt>Instructor</dt>
            <dd>{{ $class->instructor?->full_name }}</dd>
            <dd class="faculty-grade-meta">Employee ID {{ $class->instructor?->employee_no }}</dd>
        </div>
        <div>
            <dt>Subject Title</dt>
            <dd>{{ $class->subject->name }}</dd>
            <dd class="faculty-grade-meta">{{ $class->subject->code }} · {{ $class->section->name }}</dd>
        </div>
    </dl>

    <dl class="faculty-grade-schedule">
        <div>
            <dt>Room Number</dt>
            <dd>{{ $class->room?->code ?? 'TBA' }}</dd>
        </div>
        <div>
            <dt>Location</dt>
            <dd>{{ collect([$class->room?->building, $class->room?->floor])->filter()->implode(', ') ?: 'TBA' }}</dd>
        </div>
        <div>
            <dt>Schedule</dt>
            <dd>{{ $class->schedule_text ?: 'TBA' }}@if ($class->subject_term) · {{ $class->subject_term->getLabel() }}@endif</dd>
        </div>
    </dl>
</section>

@if ($sheet && $sheet->status !== GradeSheetStatus::Encoded && $sheet->status !== GradeSheetStatus::Returned)
    <p class="faculty-grade-meta" role="status">
        <x-filament::badge :color="$sheet->status->getColor()">{{ $sheet->status->getLabel() }}</x-filament::badge>
        @if ($sheet->status === GradeSheetStatus::Verified)
            The Registrar verified this grade sheet. Grades are locked.
        @else
            The Registrar has this grade sheet for verification. You can still correct grades and press Save until it is verified.
        @endif
    </p>
@endif
