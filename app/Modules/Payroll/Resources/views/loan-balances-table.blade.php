@php
    $m = fn ($v) => number_format((float) $v, 2);
    $statusLabels = ['active' => 'Active', 'paused' => 'Paused', 'paid' => 'Paid', 'removed' => 'Removed'];
@endphp
<table class="grid fees-table">
    <thead>
        <tr><th>#</th><th>Employee</th><th>Loan</th><th class="r">Loan amount</th><th class="r">Per cut-off</th><th>Deducted on</th><th>Started</th>
            <th class="r">Deducted</th><th class="r">Balance</th><th class="r">Cut-offs left</th><th>Status</th></tr>
    </thead>
    <tbody>
        @forelse ($report['rows'] as $row)
            <tr class="{{ $history ? 'b' : '' }}">
                <td>{{ $loop->iteration }}</td>
                <td>{{ $row['name'] }} <span class="muted">({{ $row['employee_no'] }})</span></td>
                <td>{{ $row['loan_name'] }}</td>
                <td class="r">{{ $m($row['loan']) }}</td>
                <td class="r">{{ $m($row['per_cutoff']) }}</td>
                <td>{{ $row['cutoff'] }}</td>
                <td>{{ $row['starts_on'] ?? '-' }}</td>
                <td class="r">{{ $m($row['deducted']) }} <span class="muted">({{ $row['deductions'] }})</span></td>
                <td class="r">{{ $m($row['balance']) }}</td>
                <td class="r">{{ $row['remaining'] ?: '-' }}</td>
                <td>{{ $statusLabels[$row['status']] ?? $row['status'] }}</td>
            </tr>
            @if ($history)
                @forelse ($row['history'] as $event)
                    <tr class="muted">
                        <td></td>
                        <td colspan="2" style="padding-left: 1.5em">{{ $event['cutoff'] }}</td>
                        <td colspan="4">{{ $event['note'] ?? ($event['pay_date'] ? 'Deducted, paid '.$event['pay_date'] : 'Deducted') }}</td>
                        <td class="r">{{ $event['amount'] !== null ? $m($event['amount']) : '' }}</td>
                        <td class="r">{{ $event['balance'] !== null ? $m($event['balance']) : '' }}</td>
                        <td colspan="2"></td>
                    </tr>
                @empty
                    <tr class="muted"><td></td><td colspan="10" style="padding-left: 1.5em">No posted deductions yet.</td></tr>
                @endforelse
            @endif
        @empty
            <tr><td colspan="11" class="c muted">No loans.</td></tr>
        @endforelse
        <tr class="b total"><td></td><td colspan="2">TOTAL ({{ $report['rows']->count() }})</td><td class="r">{{ $m($report['totals']['loan']) }}</td><td colspan="3"></td>
            <td class="r">{{ $m($report['totals']['deducted']) }}</td><td class="r">{{ $m($report['totals']['balance']) }}</td><td colspan="2"></td></tr>
    </tbody>
</table>
