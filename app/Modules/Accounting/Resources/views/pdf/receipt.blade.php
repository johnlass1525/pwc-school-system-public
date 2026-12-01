@extends('registrar::pdf.layout')

@section('title', 'Official receipt '.$payment->or_no)

@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp

    @include('registrar::pdf.partials.header')

    @if ($payment->isCancelled())
        <div style="position: fixed; top: 140px; left: 0; right: 0; text-align: center; font-size: 60px; color: #d33; opacity: .25; font-weight: bold;">CANCELLED</div>
    @endif

    <table style="margin-bottom: 8px;">
        <tr>
            <td class="doc-title" style="text-align: left; margin: 0;">Official receipt</td>
            <td class="r"><span class="label">OR no.</span> <b style="font-size: 14px;">{{ $payment->or_no }}</b><br><span class="label">Date</span> {{ $payment->paid_on->format('F j, Y') }}</td>
        </tr>
    </table>

    <table class="info" style="margin-bottom: 8px;">
        <tr>
            <td><span class="label">Received from</span><br><b>{{ mb_strtoupper($payment->payer ?: $payment->student->full_name) }}</b></td>
            <td><span class="label">Student</span><br>{{ $payment->student->student_no }} &middot; {{ $payment->student->full_name }}</td>
        </tr>
    </table>

    <table class="grid">
        <thead><tr><th>Particulars</th><th class="r" style="width: 30%;">Amount (PHP)</th></tr></thead>
        <tbody>
            @foreach ($payment->lines as $line)
                <tr><td>{{ $line->description }}</td><td class="r">{{ $m($line->amount) }}</td></tr>
            @endforeach
            <tr><td class="r b">TOTAL</td><td class="r b">{{ $m($payment->total) }}</td></tr>
        </tbody>
    </table>

    <p style="margin-top: 6px;">
        Paid by <b>{{ $payment->method->getLabel() }}</b>
        @if ($payment->check_no) &middot; Check no. {{ $payment->check_no }}, {{ $payment->bank }}{{ $payment->check_date ? ', dated '.$payment->check_date->format('M j, Y') : '' }} @endif
        @if ($payment->reference_no) &middot; Ref. {{ $payment->reference_no }} @endif
        @if ($payment->schedule) <br><span class="muted">Payment for: {{ $payment->schedule }}</span> @endif
        @if ($payment->remarks) <br><span class="muted">{{ $payment->remarks }}</span> @endif
    </p>

    @if ($payment->isCancelled())
        <p class="b" style="color: #b00;">Cancelled {{ $payment->cancelled_at?->format('M j, Y g:i A') }} by {{ $payment->canceller?->name }}: {{ $payment->cancel_reason }}</p>
    @endif

    <table class="sign" style="margin-top: 20px;">
        <tr>
            <td></td>
            <td><span class="line">{{ $payment->receiver?->name }}</span><br>Cashier</td>
        </tr>
    </table>
@endsection
