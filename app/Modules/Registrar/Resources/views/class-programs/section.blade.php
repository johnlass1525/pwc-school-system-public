@include('registrar::reports.styles')

@if (empty($section))
    <p class="rpt-muted">Choose the semester and the section.</p>
@else
    <table class="rpt-table" style="margin-bottom: 10px;">
        <tr>
            <td><strong>{{ $section->name }}</strong> ({{ $section->typeLabel() }} section)</td>
            <td>{{ $section->gradeLevel?->name }}{{ $section->program ? ' · '.$section->program->code.' - '.$section->program->name : '' }}</td>
        </tr>
        <tr><td>{{ $term->name }}</td><td>Adviser: {{ $section->adviser_name ?: '-' }} · Capacity: {{ $section->capacity }}</td></tr>
    </table>

    @if ($classes->isEmpty())
        <p class="rpt-muted">No class schedules for this section this semester.</p>
    @else
        <table class="rpt-table">
            <thead><tr><th>Code</th><th>Subject</th><th class="r">Units</th><th>Schedule</th><th>Room</th><th>Instructor</th></tr></thead>
            <tbody>
                @foreach ($classes as $class)
                    <tr>
                        <td><strong>{{ $class->subject->code }}</strong></td>
                        <td>{{ $class->subject->name }}</td>
                        <td class="r">{{ number_format((float) $class->subject->lec_units + (float) $class->subject->lab_units, 1) }}</td>
                        <td>{{ $class->schedule_text }}{{ $class->subject_term ? ' ('.$class->subject_term->getLabel().')' : '' }}</td>
                        <td>{{ $class->room?->code ?? 'TBA' }}</td>
                        <td>{{ $class->instructor?->full_name ?? 'TBA' }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="2">Total units ({{ $classes->unique('subject_id')->count() }} subjects)</td><td class="r">{{ number_format($units, 1) }}</td><td colspan="3"></td></tr>
            </tbody>
        </table>
    @endif
@endif
