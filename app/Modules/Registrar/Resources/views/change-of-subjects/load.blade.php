@include('registrar::reports.styles')

@if (! empty($student))
    <table class="rpt-table" style="margin-bottom: 10px;">
        <tr><td><strong>{{ $student['name'] }}</strong> ({{ $student['no'] }})</td><td>{{ $student['course'] }}</td></tr>
        <tr><td>{{ $student['term'] }}</td><td>{{ $student['level'] }} · Section {{ $student['section'] }}</td></tr>
    </table>
@endif

@if (empty($rows))
    <p class="rpt-muted">No subjects on the load.</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Code</th><th>Subject</th><th>Enrolled</th><th class="r">Units</th><th>Section</th><th>Schedule</th><th>Room</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><strong>{{ $row['code'] }}</strong></td>
                    <td>{{ $row['title'] }}</td>
                    <td>{{ $row['part'] }}</td>
                    <td class="r">{{ number_format($row['units'], 1) }}</td>
                    <td>{{ $row['section'] }}</td>
                    <td>{{ $row['schedule'] }}</td>
                    <td>{{ $row['room'] }}</td>
                </tr>
            @endforeach
            <tr class="total"><td colspan="3">Total units</td><td class="r">{{ number_format(array_sum(array_column($rows, 'units')), 1) }}</td><td colspan="3"></td></tr>
        </tbody>
    </table>
@endif
