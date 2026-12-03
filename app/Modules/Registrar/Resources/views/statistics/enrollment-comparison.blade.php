@include('registrar::reports.styles')

@if (empty($comparison))
    <p class="rpt-muted">Choose the two school years to compare.</p>
@elseif ($comparison['rows'] === [])
    <p class="rpt-muted">No enrolled students in either.</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Year level</th><th>Course / strand</th><th class="r">{{ $firstLabel }}</th><th class="r">{{ $secondLabel }}</th><th class="r">Change</th><th class="r">%</th></tr>
        </thead>
        <tbody>
            @foreach ($comparison['rows'] as $row)
                <tr>
                    <td>{{ $row['level'] }}</td>
                    <td>{{ $row['course'] ?: '-' }}</td>
                    <td class="r">{{ $row['first'] }}</td>
                    <td class="r">{{ $row['second'] }}</td>
                    <td class="r" style="color: {{ $row['change'] < 0 ? 'var(--danger-600)' : ($row['change'] > 0 ? 'var(--success-600)' : 'inherit') }}">{{ $row['change'] > 0 ? '+' : '' }}{{ $row['change'] }}</td>
                    <td class="r">{{ $row['percent'] === null ? 'New' : ($row['percent'] > 0 ? '+' : '').$row['percent'].'%' }}</td>
                </tr>
            @endforeach
            @php
                $change = $comparison['second'] - $comparison['first'];
            @endphp
            <tr class="total">
                <td colspan="2">Total enrollees</td>
                <td class="r">{{ $comparison['first'] }}</td>
                <td class="r">{{ $comparison['second'] }}</td>
                <td class="r">{{ $change > 0 ? '+' : '' }}{{ $change }}</td>
                <td class="r">{{ $comparison['first'] > 0 ? (($change > 0 ? '+' : '').round($change / $comparison['first'] * 100, 1).'%') : '-' }}</td>
            </tr>
        </tbody>
    </table>
@endif
