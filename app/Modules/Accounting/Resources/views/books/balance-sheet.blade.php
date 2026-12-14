{{-- Balance Sheet at a date. --}}
@php $b = fn ($v) => number_format((float) $v, 2); $amt = fn ($row) => $row['signed'] < 0 ? '('.number_format((float) $row['amount'], 2).')' : number_format((float) $row['amount'], 2); @endphp
<x-filament::section>
    @include('accounting::books.styles')
    <div class="bk-title"><b>{{ $school }}</b>BALANCE SHEET<br><span class="bk-muted">As of {{ \Illuminate\Support\Carbon::parse($asOf)->format('F j, Y') }}</span></div>
    <table class="bk-table" style="max-width: 46rem; margin: 0 auto">
        <tbody>
            <tr class="bk-head"><td colspan="2">Assets</td></tr>
            @foreach ($sheet['asset'] as $row)
                <tr><td class="bk-indent">{{ $row['account']->name }}</td><td class="bk-r">{{ $amt($row) }}</td></tr>
            @endforeach
            <tr class="bk-total"><td>Total assets</td><td class="bk-r">{{ $b($sheet['total_asset']) }}</td></tr>
            <tr class="bk-head"><td colspan="2">Liabilities</td></tr>
            @forelse ($sheet['liability'] as $row)
                <tr><td class="bk-indent">{{ $row['account']->name }}</td><td class="bk-r">{{ $amt($row) }}</td></tr>
            @empty
                <tr><td class="bk-indent bk-muted" colspan="2">None</td></tr>
            @endforelse
            <tr class="bk-sub"><td>Total liabilities</td><td class="bk-r">{{ $b($sheet['total_liability']) }}</td></tr>
            <tr class="bk-head"><td colspan="2">Equity</td></tr>
            @foreach ($sheet['equity'] as $row)
                <tr><td class="bk-indent">{{ $row['account']->name }}</td><td class="bk-r">{{ $amt($row) }}</td></tr>
            @endforeach
            <tr><td class="bk-indent">Net income to date</td><td class="bk-r">{{ $b($sheet['net_income']) }}</td></tr>
            <tr class="bk-sub"><td>Total equity</td><td class="bk-r">{{ $b($sheet['total_equity']) }}</td></tr>
            <tr class="bk-total"><td>Total liabilities and equity</td><td class="bk-r">{{ $b($sheet['total_liability'] + $sheet['total_equity']) }}</td></tr>
        </tbody>
    </table>
    <p style="margin-top:.5rem; text-align:center">@if ($sheet['balanced'])<span class="bk-ok">Assets = liabilities + equity.</span>@else<span class="bk-warn">Out of balance.</span>@endif</p>
</x-filament::section>
