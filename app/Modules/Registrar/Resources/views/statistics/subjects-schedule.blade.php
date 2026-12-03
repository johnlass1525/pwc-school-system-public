@include('registrar::reports.styles')

@if (empty($rows))
    <p class="rpt-muted">No class schedules for this school year and semester.</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Section</th><th>Code</th><th>Subject</th><th>Schedule</th><th>Room</th><th>Instructor</th><th class="r">Students / capacity</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['section'] }}</td>
                    <td><strong>{{ $row['code'] }}</strong></td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['schedule'] }}</td>
                    <td>{{ $row['room'] }}</td>
                    <td>{{ $row['instructor'] }}</td>
                    <td class="r" style="color: {{ $row['students'] >= $row['capacity'] && $row['capacity'] > 0 ? 'var(--danger-600)' : 'inherit' }}">{{ $row['students'] }} / {{ $row['capacity'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
