@include('registrar::reports.styles')

@if (empty($rows))
    <p class="rpt-muted">No subjects taken for this school year and semester.</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Code</th><th>Subject</th><th class="r">Students</th><th class="r">Dropped / withdrawn</th><th class="r">Sections</th><th class="r">Min</th><th class="r">Max</th><th>Class size</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td><strong>{{ $row['code'] }}</strong></td>
                    <td>{{ $row['name'] }}</td>
                    <td class="r">{{ $row['students'] }}</td>
                    <td class="r">{{ $row['dropped'] }}</td>
                    <td class="r">{{ $row['sections'] }}</td>
                    <td class="r">{{ $row['min'] ?? '-' }}</td>
                    <td class="r">{{ $row['max'] ?? '-' }}</td>
                    <td style="color: {{ $row['flag'] ? 'var(--warning-600)' : 'inherit' }}">{{ $row['flag'] ?? 'OK' }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2">{{ count($rows) }} subjects</td>
                <td class="r">{{ array_sum(array_column($rows, 'students')) }}</td>
                <td class="r">{{ array_sum(array_column($rows, 'dropped')) }}</td>
                <td colspan="4"></td>
            </tr>
        </tbody>
    </table>
@endif
