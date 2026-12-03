@include('registrar::reports.styles')

@if (empty($rows))
    <p class="rpt-muted">No rooms set up for subject assignment.</p>
@else
    <table class="rpt-table">
        <thead>
            <tr><th>Room</th><th>Building</th><th>Type</th><th class="r">Classes</th><th class="r">Hours a week</th><th>Days used</th><th class="r">Capacity</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr @if ($row['classes'] === 0) style="color: var(--gray-400)" @endif>
                    <td><strong>{{ $row['room'] }}</strong></td>
                    <td>{{ $row['building'] ?: '-' }}</td>
                    <td>{{ $row['type'] ?: '-' }}</td>
                    <td class="r">{{ $row['classes'] }}</td>
                    <td class="r">{{ rtrim(rtrim(number_format($row['hours'], 1), '0'), '.') }}</td>
                    <td>{{ $row['days'] }}</td>
                    <td class="r">{{ $row['capacity'] ?? '-' }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="3">{{ count($rows) }} rooms ({{ count(array_filter($rows, fn ($r) => $r['classes'] > 0)) }} in use)</td>
                <td class="r">{{ array_sum(array_column($rows, 'classes')) }}</td>
                <td class="r">{{ rtrim(rtrim(number_format(array_sum(array_column($rows, 'hours')), 1), '0'), '.') }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
@endif
