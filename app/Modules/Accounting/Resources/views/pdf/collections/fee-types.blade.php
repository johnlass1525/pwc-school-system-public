@extends('registrar::pdf.layout')
@section('title', 'Collections by fee type')
@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Collections by fee type</div>
    <p class="c">{{ $period }}{{ $cashierName ? ' · Cashier: '.$cashierName : '' }}</p>
    <table class="grid">
        <thead><tr><th>Fee type</th><th class="r" style="width: 12%;">ORs</th><th class="r" style="width: 20%;">Amount</th></tr></thead>
        <tbody>
            @foreach ($sections as $section)
                <tr class="b"><td colspan="3">{{ mb_strtoupper($section['label']) }}</td></tr>
                @forelse ($section['rows'] as $row)
                    <tr><td style="padding-left: 18px;">{{ $row['label'] }}</td><td class="r">{{ $row['count'] }}</td><td class="r">{{ $m($row['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="muted" style="padding-left: 18px;">None</td></tr>
                @endforelse
                <tr class="b"><td colspan="2" style="padding-left: 18px;">Subtotal</td><td class="r">{{ $m($section['total']) }}</td></tr>
            @endforeach
            <tr class="b"><td colspan="2">TOTAL COLLECTION</td><td class="r">{{ $m($total) }}</td></tr>
        </tbody>
    </table>
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Valid ORs only.</div>
@endsection
