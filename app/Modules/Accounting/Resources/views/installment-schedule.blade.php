@php
    $peso = fn ($v) => '₱'.number_format((float) $v, 2);
@endphp
@include('accounting::partials.styles')

<div class="fees-box">
    @if ($open->isEmpty())
        <p class="fees-muted">No remaining balance on assessed terms. Downpayments before enrollment are taken on Assessed Fees (Enrollment).</p>
    @endif

    @foreach ($open as $item)
        @php $a = $item['account']; @endphp
        <div class="fees-card">
            <h4>
                {{ $a['enrollment']->term->name }} · {{ $a['enrollment']->gradeLevel?->name }}{{ $a['enrollment']->program ? ' · '.$a['enrollment']->program->code : '' }}
            </h4>
            <div class="fees-stats" style="margin-bottom: .75rem;">
                <div class="fees-stat"><div class="k">Assessed</div><div class="v">{{ $peso($a['assessed']) }}</div></div>
                <div class="fees-stat"><div class="k">Adjustments</div><div class="v">{{ $peso($a['adjustments']) }}</div></div>
                <div class="fees-stat"><div class="k">Paid</div><div class="v">{{ $peso($a['paid']) }}</div></div>
                <div class="fees-stat"><div class="k">Remaining balance</div><div class="v">{{ $peso($a['balance']) }}</div></div>
            </div>
            <table class="fees-table">
                <thead>
                    <tr><th>Payment</th><th>Due</th><th class="r">Amount</th><th class="r">Paid</th><th class="r">Remaining</th><th class="r">Status</th></tr>
                </thead>
                <tbody>
                    @foreach ($item['rows'] as $row)
                        <tr @class(['muted' => $row['status'] === 'Paid'])>
                            <td>{{ $row['label'] }}</td>
                            <td>{{ $row['due_on']?->format('M j, Y') ?? '-' }}</td>
                            <td class="r">{{ $peso($row['amount']) }}</td>
                            <td class="r">{{ $peso($row['paid']) }}</td>
                            <td class="r">{{ $peso($row['remaining']) }}</td>
                            <td class="r">{{ $row['status'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="total"><td colspan="4">Due now</td><td class="r">{{ $peso($item['due_now']) }}</td><td></td></tr>
                </tbody>
            </table>
        </div>
    @endforeach
</div>
