@include('registrar::reports.styles')

@if (! $summary)
    <p class="rpt-muted">Choose a school year.</p>
@elseif ($summary['rows'] === [])
    <p class="rpt-muted">No enrolled students for this school year and semester.</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Year level</th><th>Course / strand</th><th class="r">Male</th><th class="r">Female</th><th class="r">Total</th><th class="r">Block</th><th class="r">Irregular</th></tr>
        </thead>
        <tbody>
            @foreach ($summary['rows'] as $row)
                <tr>
                    <td>{{ $row['level'] }}</td>
                    <td>{{ $row['course'] ?: '-' }}</td>
                    <td class="r">{{ $row['male'] }}</td>
                    <td class="r">{{ $row['female'] }}</td>
                    <td class="r"><strong>{{ $row['total'] }}</strong></td>
                    <td class="r">{{ $row['block'] }}</td>
                    <td class="r">{{ $row['irregular'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2">Total enrolled</td>
                <td class="r">{{ $summary['total']['male'] }}</td>
                <td class="r">{{ $summary['total']['female'] }}</td>
                <td class="r">{{ $summary['total']['total'] }}</td>
                <td class="r">{{ $summary['total']['block'] }}</td>
                <td class="r">{{ $summary['total']['irregular'] }}</td>
            </tr>
        </tbody>
    </table>
@endif
