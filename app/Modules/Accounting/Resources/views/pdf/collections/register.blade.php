@extends('registrar::pdf.layout')
@section('title', 'OR register')
@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Official receipt register</div>
    <p class="c">{{ $period }}{{ $cashierName ? ' · Cashier: '.$cashierName : '' }}</p>
    <table class="grid" style="font-size: 9px;">
        <thead><tr><th>OR no.</th><th>Date</th><th>Student / payer</th><th>Particulars</th><th>Paid by</th><th>Cashier</th><th class="r">Amount</th></tr></thead>
        <tbody>
            @forelse ($payments as $p)
                <tr @if ($p->isCancelled()) style="color: #888;" @endif>
                    <td>{{ $p->or_no }}</td><td>{{ $p->paid_on->format('m/d/Y') }}</td>
                    <td>{{ $p->student?->student_no }} {{ $p->student?->full_name }}</td>
                    <td>{{ $p->lines->pluck('description')->implode('; ') }}</td>
                    <td>{{ $p->method->getLabel() }}{{ $p->check_no ? ' #'.$p->check_no : '' }}</td>
                    <td>{{ $p->receiver?->name }}</td>
                    <td class="r">{{ $p->isCancelled() ? 'CANCELLED' : $m($p->total) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="c muted">No ORs in this period.</td></tr>
            @endforelse
            <tr class="b"><td colspan="6">TOTAL ({{ $valid }} valid, {{ $cancelled }} cancelled)</td><td class="r">{{ $m($total) }}</td></tr>
        </tbody>
    </table>
    <p><b>Missing OR numbers:</b> {{ $gap_count ? implode(', ', $gaps).($gap_count > count($gaps) ? ' ... and '.($gap_count - count($gaps)).' more' : '') : 'none' }}</p>
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}.</div>
@endsection
