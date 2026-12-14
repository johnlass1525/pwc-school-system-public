{{-- Income Statement for a period. --}}
@php $b = fn ($v) => number_format((float) $v, 2); $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('F j, Y'); @endphp
<x-filament::section>
    @include('accounting::books.styles')
    <div class="bk-title"><b>{{ $school }}</b>INCOME STATEMENT<br><span class="bk-muted">For the period {{ $day($from) }} to {{ $day($to) }}</span></div>
    <table class="bk-table" style="max-width: 46rem; margin: 0 auto">
        <tbody>
            <tr class="bk-head"><td colspan="2">Revenue</td></tr>
            @forelse ($income['revenue'] as $row)
                <tr><td class="bk-indent">{{ $row['account']->name }}</td><td class="bk-r">{{ $row['signed'] < 0 ? '('.$b($row['amount']).')' : $b($row['amount']) }}</td></tr>
            @empty
                <tr><td class="bk-indent bk-muted" colspan="2">None</td></tr>
            @endforelse
            <tr class="bk-sub"><td>Net revenue</td><td class="bk-r">{{ $b($income['total_revenue']) }}</td></tr>
            <tr class="bk-head"><td colspan="2">Expenses</td></tr>
            @forelse ($income['expense'] as $row)
                <tr><td class="bk-indent">{{ $row['account']->name }}</td><td class="bk-r">{{ $b($row['signed']) }}</td></tr>
            @empty
                <tr><td class="bk-indent bk-muted" colspan="2">None</td></tr>
            @endforelse
            <tr class="bk-sub"><td>Total expenses</td><td class="bk-r">{{ $b($income['total_expense']) }}</td></tr>
            <tr class="bk-total"><td>{{ $income['net_income'] < 0 ? 'Net loss' : 'Net income' }}</td><td class="bk-r">{{ $b($income['net_income']) }}</td></tr>
        </tbody>
    </table>
</x-filament::section>
