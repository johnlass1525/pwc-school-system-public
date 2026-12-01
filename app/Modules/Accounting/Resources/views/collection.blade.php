@php
    $peso = fn ($v) => '₱'.number_format((float) $v, 2);
@endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Total collection</div><div class="v" style="color: var(--primary-700)">{{ $peso($total) }}</div></div>
        @foreach ($by_method as $method => $amount)
            <div class="fees-stat"><div class="k">{{ $method }}</div><div class="v">{{ $peso($amount) }}</div></div>
        @endforeach
    </div>

    @if ($payments->isEmpty())
        <p class="fees-muted">No payments in this period.</p>
    @else
        <table class="fees-table">
            <thead><tr><th>Date</th><th>OR no.</th><th>Student</th><th>Particulars</th><th>Paid by</th><th>Cashier</th><th class="r">Amount</th></tr></thead>
            <tbody>
                @foreach ($payments as $p)
                    <tr @class(['cancelled' => $p->isCancelled()])>
                        <td>{{ $p->paid_on->format('M j, Y') }}</td>
                        <td>{{ $p->or_no }}</td>
                        <td>{{ $p->student?->student_no }} · {{ $p->student?->full_name }}</td>
                        <td>{{ $p->lines->pluck('description')->implode('; ') }}</td>
                        <td>{{ $p->method->getLabel() }}{{ $p->check_no ? ' #'.$p->check_no : '' }}</td>
                        <td>{{ $p->receiver?->name }}</td>
                        <td class="r">{{ $peso($p->total) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="6">Total ({{ $valid->count() }} ORs{{ $cancelled->isNotEmpty() ? ', '.$cancelled->count().' cancelled not counted' : '' }})</td><td class="r">{{ $peso($total) }}</td></tr>
            </tbody>
        </table>

        @if (count($by_cashier) > 1)
            <div class="fees-card">
                <h4>By cashier</h4>
                <table class="fees-table">
                    @foreach ($by_cashier as $name => $amount)
                        <tr><td>{{ $name }}</td><td class="r">{{ $peso($amount) }}</td></tr>
                    @endforeach
                </table>
            </div>
        @endif
    @endif
</div>
