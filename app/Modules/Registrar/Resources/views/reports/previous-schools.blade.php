@include('registrar::reports.styles')

@if ($rows === [])
    <p class="rpt-muted">No students for this choice.</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Previous school</th><th class="r">Male</th><th class="r">Female</th><th class="r">Total</th><th class="r">From public school</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['school'] }}</td>
                    <td class="r">{{ $row['male'] }}</td>
                    <td class="r">{{ $row['female'] }}</td>
                    <td class="r"><strong>{{ $row['total'] }}</strong></td>
                    <td class="r">{{ $row['public'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>Total ({{ count($rows) }} schools)</td>
                <td class="r">{{ array_sum(array_column($rows, 'male')) }}</td>
                <td class="r">{{ array_sum(array_column($rows, 'female')) }}</td>
                <td class="r">{{ array_sum(array_column($rows, 'total')) }}</td>
                <td class="r">{{ array_sum(array_column($rows, 'public')) }}</td>
            </tr>
        </tbody>
    </table>
@endif
