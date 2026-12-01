@php
    $peso = fn ($v) => '₱'.number_format((float) $v, 2);
    $total = $accounts->sum('balance');
@endphp
@include('accounting::partials.styles')

<div class="fees-box">
    @foreach ($pending ?? [] as $p)
        <div class="fees-note">Downpayment paid for {{ $p['term']?->name }}: {{ $peso($p['amount']) }} (not enrolled yet; the student can now be enrolled).</div>
    @endforeach
    @if ($accounts->isEmpty())
        <p class="fees-muted">No enrollments yet. Non-tuition items can still be paid.</p>
    @else
        <table class="fees-table">
            <thead>
                <tr><th>School year / term</th><th>Level</th><th class="r">Assessed</th><th class="r">Adjustments</th><th class="r">Paid</th><th class="r">Balance</th></tr>
            </thead>
            <tbody>
                @foreach ($accounts as $a)
                    <tr @class(['muted' => $a['balance'] <= 0])>
                        <td>{{ $a['enrollment']->term->name }} @if (! $a['enrollment']->assessment()->exists())<span class="fees-muted">(not assessed)</span>@endif</td>
                        <td>{{ $a['enrollment']->gradeLevel?->name }}{{ $a['enrollment']->program ? ' · '.$a['enrollment']->program->code : '' }}</td>
                        <td class="r">{{ $peso($a['assessed']) }}</td>
                        <td class="r">{{ $peso($a['adjustments']) }}</td>
                        <td class="r">{{ $peso($a['paid']) }}</td>
                        <td class="r"><strong>{{ $peso($a['balance']) }}</strong></td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="5">Total balance</td><td class="r">{{ $peso($total) }}</td></tr>
            </tbody>
        </table>

        @php
            $latest = $accounts->last()['enrollment'];
            $installments = $latest->assessment?->installments ?? collect();
            $paidLatest = $accounts->last()['paid'];
            $running = 0;
        @endphp
        @if ($installments->count() > 1)
            <div class="fees-card">
                <h4>Installments, {{ $latest->term->name }}</h4>
                <table class="fees-table">
                    <thead><tr><th>Payment</th><th>Due</th><th class="r">Amount</th><th class="r">Status</th></tr></thead>
                    <tbody>
                        @foreach ($installments as $i)
                            @php $running += (float) $i->amount; @endphp
                            <tr>
                                <td>{{ $i->label }}</td>
                                <td>{{ $i->due_on?->format('M j, Y') ?? '-' }}</td>
                                <td class="r">{{ $peso($i->amount) }}</td>
                                <td class="r">{{ $paidLatest + 0.001 >= $running ? 'Paid' : ($i->due_on?->isPast() ? 'Due' : 'Not yet due') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
