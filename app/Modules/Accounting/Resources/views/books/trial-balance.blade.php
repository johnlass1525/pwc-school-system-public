{{-- Trial Balance at a date. --}}
@php $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : ''; @endphp
<x-filament::section>
    @include('accounting::books.styles')
    <div class="bk-title"><b>{{ $school }}</b>TRIAL BALANCE<br><span class="bk-muted">As of {{ \Illuminate\Support\Carbon::parse($asOf)->format('F j, Y') }}</span></div>
    <table class="bk-table">
        <thead><tr><th>Code</th><th>Account</th><th class="bk-r">Debit</th><th class="bk-r">Credit</th></tr></thead>
        <tbody>
            @forelse ($trial['rows'] as $row)
                <tr><td>{{ $row['account']->code }}</td><td>{{ $row['account']->name }}</td><td class="bk-r">{{ $m($row['debit']) }}</td><td class="bk-r">{{ $m($row['credit']) }}</td></tr>
            @empty
                <tr><td colspan="4" class="bk-muted">No entries yet.</td></tr>
            @endforelse
            <tr class="bk-total"><td colspan="2">Total</td><td class="bk-r">{{ number_format($trial['debit'], 2) }}</td><td class="bk-r">{{ number_format($trial['credit'], 2) }}</td></tr>
        </tbody>
    </table>
    <p style="margin-top:.5rem">@if (round($trial['debit'] - $trial['credit'], 2) == 0)<span class="bk-ok">Balanced.</span>@else<span class="bk-warn">Not balanced: difference {{ number_format($trial['debit'] - $trial['credit'], 2) }}.</span>@endif</p>
</x-filament::section>
