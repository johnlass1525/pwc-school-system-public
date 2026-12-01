@extends('registrar::pdf.layout')

@section('title', 'Cash collection')

@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp

    @include('registrar::pdf.partials.header')

    <div class="doc-title">Daily cash collection report</div>
    <p class="c">
        {{ \Illuminate\Support\Carbon::parse($from)->format('F j, Y') }}{{ $from !== $to ? ' to '.\Illuminate\Support\Carbon::parse($to)->format('F j, Y') : '' }}
        {{ $cashierName ? ' · Cashier: '.$cashierName : '' }}
    </p>

    <table class="grid">
        <thead><tr><th>Date</th><th>OR no.</th><th>Student</th><th>Particulars</th><th>Paid by</th><th>Cashier</th><th class="r">Amount</th></tr></thead>
        <tbody>
            @forelse ($payments as $p)
                <tr @if ($p->isCancelled()) style="color: #999;" @endif>
                    <td>{{ $p->paid_on->format('m/d/Y') }}</td>
                    <td>{{ $p->or_no }}{{ $p->isCancelled() ? ' (CANCELLED)' : '' }}</td>
                    <td>{{ $p->student?->student_no }} {{ $p->student?->full_name }}</td>
                    <td>{{ $p->lines->pluck('description')->implode('; ') }}</td>
                    <td>{{ $p->method->getLabel() }}{{ $p->check_no ? ' #'.$p->check_no : '' }}</td>
                    <td>{{ $p->receiver?->name }}</td>
                    <td class="r">{{ $p->isCancelled() ? '-' : $m($p->total) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted c">No payments.</td></tr>
            @endforelse
            <tr><td colspan="6" class="r b">TOTAL ({{ $valid->count() }} ORs)</td><td class="r b">{{ $m($total) }}</td></tr>
        </tbody>
    </table>

    <table style="margin-top: 12px; width: 50%;">
        <tr><td class="b" colspan="2">By payment method</td></tr>
        @foreach ($by_method as $method => $amount)
            <tr><td>{{ $method }}</td><td class="r">{{ $m($amount) }}</td></tr>
        @endforeach
    </table>

    <table class="sign">
        <tr>
            <td><span class="line">&nbsp;</span><br>Prepared by (cashier)</td>
            <td><span class="line">&nbsp;</span><br>Checked by</td>
        </tr>
    </table>

    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }}. Amounts in Philippine pesos. Cancelled ORs are not counted.</div>
@endsection
