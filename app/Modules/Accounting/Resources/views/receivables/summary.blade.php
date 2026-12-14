@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <p class="fees-muted">{{ $heading }} · as of {{ today()->format('F j, Y') }}</p>
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Net receivable</div><div class="v">{{ $peso($total['receivable']) }}</div></div>
        <div class="fees-stat"><div class="k">Collected</div><div class="v" style="color: var(--success-700, #15803d)">{{ $peso($total['paid']) }}</div></div>
        <div class="fees-stat"><div class="k">Balance</div><div class="v" style="color: var(--primary-700)">{{ $peso($total['balance']) }}</div></div>
        <div class="fees-stat"><div class="k">Overdue</div><div class="v" style="color: var(--danger-700, #b91c1c)">{{ $peso($total['overdue']) }}</div></div>
        <div class="fees-stat"><div class="k">Collected %</div><div class="v">{{ $total['collected_percent'] === null ? '-' : $total['collected_percent'].'%' }}</div></div>
        <div class="fees-stat"><div class="k">Accounts with balance</div><div class="v">{{ number_format($total['with_balance']) }} / {{ number_format($total['accounts']) }}</div></div>
    </div>

    @if ($groups->isEmpty())
        <p class="fees-muted">No assessed accounts for these filters.</p>
    @else
        <div style="overflow-x: auto;">
            <table class="fees-table">
                <thead><tr>
                    <th>{{ $groupLabel }}</th><th class="r">Accounts</th><th class="r">Assessed</th><th class="r">Discounts</th><th class="r">Added charges</th>
                    <th class="r">Net receivable</th><th class="r">Collected</th><th class="r">Balance</th><th class="r">Overdue</th><th class="r">%</th>
                </tr></thead>
                <tbody>
                    @foreach ([...$groups, $total] as $g)
                        <tr @class(['total' => $loop->last])>
                            <td>{{ $groupLabel === 'Year / grade level' && ! $loop->last ? preg_replace('/^\d+ /', '', $g['label']) : $g['label'] }}</td>
                            <td class="r">{{ number_format($g['accounts']) }}</td>
                            <td class="r">{{ $peso($g['gross']) }}</td>
                            <td class="r">{{ $peso($g['discounts']) }}</td>
                            <td class="r">{{ $peso($g['charges']) }}</td>
                            <td class="r">{{ $peso($g['receivable']) }}</td>
                            <td class="r">{{ $peso($g['paid']) }}</td>
                            <td class="r">{{ $peso($g['balance']) }}</td>
                            <td class="r">{{ $peso($g['overdue']) }}</td>
                            <td class="r">{{ $g['collected_percent'] === null ? '-' : $g['collected_percent'].'%' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="fees-card">
            <h4>Unpaid installments by days past due</h4>
            <table class="fees-table">
                <thead><tr>@foreach ($buckets as $label)<th class="r">{{ $label }}</th>@endforeach<th class="r">Total balance</th></tr></thead>
                <tbody><tr>@foreach ($buckets as $key => $label)<td class="r">{{ $peso($total['aging'][$key]) }}</td>@endforeach<td class="r"><b>{{ $peso(array_sum($total['aging'])) }}</b></td></tr></tbody>
            </table>
            @if ($total['overpaid'] > 0)
                <p class="fees-muted">Overpayments (credit balances, not in the balance): {{ $peso($total['overpaid']) }}.</p>
            @endif
        </div>
    @endif
</div>
