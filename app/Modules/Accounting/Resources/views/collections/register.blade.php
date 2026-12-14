@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Valid ORs</div><div class="v">{{ number_format($valid) }}</div></div>
        <div class="fees-stat"><div class="k">Total</div><div class="v" style="color: var(--primary-700)">{{ $peso($total) }}</div></div>
        <div class="fees-stat"><div class="k">Cancelled</div><div class="v">{{ $cancelled }}</div></div>
        <div class="fees-stat"><div class="k">Missing OR numbers</div><div class="v" @if ($gap_count) style="color: var(--danger-700, #b91c1c)" @endif>{{ number_format($gap_count) }}</div></div>
    </div>

    @if ($gap_count)
        <div class="fees-card">
            <h4>Missing OR numbers (between the first and last OR of the period)</h4>
            <p style="font-family: monospace; font-size: .8rem; line-height: 1.6;">{{ implode(', ', $gaps) }}{{ $gap_count > count($gaps) ? ' ... and '.number_format($gap_count - count($gaps)).' more' : '' }}</p>
            <p class="fees-muted">An OR number not used in this period may have been issued on another date, spoiled, or skipped. Check the OR booklets.</p>
        </div>
    @endif

    @if ($payments->isEmpty())
        <p class="fees-muted">No ORs in this period.</p>
    @else
        <div style="overflow-x: auto;">
            <table class="fees-table">
                <thead><tr><th>OR no.</th><th>Date</th><th>Student / payer</th><th>Particulars</th><th>Paid by</th><th>Cashier</th><th class="r">Amount</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($payments as $p)
                        <tr @class(['cancelled' => $p->isCancelled()])>
                            <td>{{ $p->or_no }}</td>
                            <td>{{ $p->paid_on->format('M j, Y') }}</td>
                            <td>{{ $p->student?->student_no }} · {{ $p->student?->full_name }}{{ $p->payer ? ' ('.$p->payer.')' : '' }}</td>
                            <td>{{ $p->lines->pluck('description')->implode('; ') }}</td>
                            <td>{{ $p->method->getLabel() }}{{ $p->check_no ? ' #'.$p->check_no : '' }}</td>
                            <td>{{ $p->receiver?->name }}</td>
                            <td class="r">{{ $peso($p->total) }}</td>
                            <td>{{ $p->isCancelled() ? 'Cancelled'.($p->cancel_reason ? ': '.$p->cancel_reason : '') : 'Valid' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
