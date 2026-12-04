@include('registrar::reports.styles')

@if ($rows === null)
    <p class="rpt-muted">Choose the semester.</p>
@elseif ($rows === [])
    <p class="rpt-muted">No faculty for this semester (no lists of subjects they can teach, no classes assigned).</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Employee ID</th><th>Faculty</th><th>Department</th><th class="r">Classes</th><th class="r">Units</th><th class="r">Maximum</th><th>Standing</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['employee']->employee_no }}</td>
                    <td><strong>{{ $row['employee']->full_name }}</strong></td>
                    <td>{{ $row['employee']->department?->name ?? '-' }}</td>
                    <td class="r">{{ $row['classes'] }}</td>
                    <td class="r">{{ number_format($row['units'], 1) }}</td>
                    <td class="r">{{ $row['max'] !== null ? number_format($row['max'], 1) : '-' }}</td>
                    <td style="color: {{ $row['status'] === 'Overload' ? 'var(--danger-600)' : 'inherit' }}">{{ $row['status'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="3">{{ count($rows) }} faculty</td>
                <td class="r">{{ array_sum(array_column($rows, 'classes')) }}</td>
                <td class="r">{{ number_format(array_sum(array_column($rows, 'units')), 1) }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
@endif
