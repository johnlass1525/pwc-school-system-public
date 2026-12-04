@include('registrar::reports.styles')

@if (empty($employee))
    <p class="rpt-muted">Choose the semester and the faculty member.</p>
@else
    <table class="rpt-table" style="margin-bottom: 10px;">
        <tr><td><strong>{{ $employee->full_name }}</strong> ({{ $employee->employee_no }})</td><td>{{ $employee->department?->name ?? '-' }} · {{ $employee->position?->title ?? '-' }}</td></tr>
        <tr><td>{{ $term->name }}</td><td>Employment status: {{ $employee->employment_status?->getLabel() ?? '-' }}</td></tr>
    </table>

    @if ($classes === [])
        <p class="rpt-muted">No classes assigned for this semester.</p>
    @else
        <table class="rpt-table">
            <thead><tr><th>Code</th><th>Subject</th><th>Section</th><th class="r">Units</th><th>Schedule</th><th>Room</th></tr></thead>
            <tbody>
                @foreach ($classes as $class)
                    <tr>
                        <td><strong>{{ $class['code'] }}</strong></td>
                        <td>{{ $class['title'] }}</td>
                        <td>{{ $class['section'] }}</td>
                        <td class="r">{{ number_format($class['units'], 1) }}</td>
                        <td>{{ $class['schedule'] }}</td>
                        <td>{{ $class['room'] }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="3">Total teaching load ({{ count($classes) }} classes)</td>
                    <td class="r">{{ number_format($units, 1) }}</td>
                    <td colspan="2">Maximum load: {{ $max !== null ? number_format((float) $max, 1).' units' : 'not set' }}</td>
                </tr>
            </tbody>
        </table>
    @endif

    <table style="width: 100%; margin-top: 40px;">
        <tr>
            <td style="width: 33%; text-align: center; padding-top: 30px;"><span style="border-top: 1px solid #111; padding-top: 3px; display: inline-block; min-width: 180px;">Conforme: {{ $employee->full_name }}</span></td>
            <td style="width: 33%; text-align: center; padding-top: 30px;"><span style="border-top: 1px solid #111; padding-top: 3px; display: inline-block; min-width: 180px;">Dean / Principal</span></td>
            <td style="width: 33%; text-align: center; padding-top: 30px;"><span style="border-top: 1px solid #111; padding-top: 3px; display: inline-block; min-width: 180px;">Registrar</span></td>
        </tr>
    </table>
@endif
