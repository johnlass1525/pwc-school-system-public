@include('accounting::partials.styles')
@php
    $valid = $rows->whereNull('error');
    $errors = $rows->whereNotNull('error');
@endphp
<div class="fees-box">
    <p>
        <strong>{{ $valid->count() }}</strong> of {{ $rows->count() }} rows can be imported, totalling
        <strong>₱{{ number_format($valid->sum('amount'), 2) }}</strong>, as of {{ \Illuminate\Support\Carbon::parse($asOf)->format('M j, Y') }}.
        @if ($errors->isNotEmpty())
            <span style="color: rgb(220 38 38);">{{ $errors->count() }} {{ $errors->count() === 1 ? 'row has an error and is' : 'rows have errors and are' }} skipped</span>; fix them in the file and upload it again, or add them one at a time.
        @endif
    </p>
    <table class="fees-table">
        <thead>
            <tr><th>Line</th><th>Student</th><th>From</th><th>Year level</th><th>Description</th><th class="r">Amount</th><th>Status</th></tr>
        </thead>
        <tbody>
            @foreach ($rows->sortBy(fn ($r) => [$r['error'] === null ? 1 : 0, $r['line']]) as $row)
                <tr>
                    <td>{{ $row['line'] }}</td>
                    <td>{{ $row['student'] }}</td>
                    <td>{{ $row['term'] }}</td>
                    <td>{{ $row['level'] }}</td>
                    <td>{{ $row['description'] !== '' ? $row['description'] : ($row['error'] ? '' : 'Old balance '.$row['term']) }}</td>
                    <td class="r">{{ $row['amount'] > 0 ? number_format($row['amount'], 2) : $row['amount'] }}</td>
                    <td>@if ($row['error'])<span style="color: rgb(220 38 38);">{{ $row['error'] }}</span>@else OK @endif</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="total"><td colspan="5">To import</td><td class="r">{{ number_format($valid->sum('amount'), 2) }}</td><td></td></tr>
        </tfoot>
    </table>
</div>
