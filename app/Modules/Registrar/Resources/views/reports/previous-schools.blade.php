@include('registrar::reports.styles')

@if ($rows === null)
    <p class="rpt-muted">Choose the school year and term, then click Proceed.</p>
@elseif ($rows === [])
    <p class="rpt-muted">No enrollees for this choice.</p>
@elseif (($mode ?? 'summary') === 'detailed' && $detail !== null)
    <p style="font-weight: 700; margin-bottom: .5rem">DETAILED REPORT</p>
    <table class="rpt-table">
        <thead>
            <tr><th>Previous school / course and year level</th><th class="r">Male</th><th class="r">Female</th><th class="r">Total</th><th class="r">From public school</th></tr>
        </thead>
        <tbody>
            @foreach ($detail as $school => $courses)
                <tr class="total"><td colspan="5">{{ $school }}</td></tr>
                @foreach ($courses as $course)
                    <tr>
                        <td style="padding-left: 1.5rem">{{ $course['course'] }}</td>
                        <td class="r">{{ $course['male'] }}</td>
                        <td class="r">{{ $course['female'] }}</td>
                        <td class="r"><strong>{{ $course['total'] }}</strong></td>
                        <td class="r">{{ $course['public'] }}</td>
                    </tr>
                @endforeach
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
