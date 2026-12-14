@extends('registrar::pdf.layout')
@section('title', 'Trial balance')
@section('content')
    @php $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : ''; @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Trial balance</div>
    <p class="c">As of {{ \Illuminate\Support\Carbon::parse($asOf)->format('F j, Y') }}</p>
    <table class="grid">
        <thead><tr><th style="width: 12%;">Code</th><th>Account</th><th class="r" style="width: 20%;">Debit</th><th class="r" style="width: 20%;">Credit</th></tr></thead>
        <tbody>
            @forelse ($trial['rows'] as $row)
                <tr><td>{{ $row['account']->code }}</td><td>{{ $row['account']->name }}</td><td class="r">{{ $m($row['debit']) }}</td><td class="r">{{ $m($row['credit']) }}</td></tr>
            @empty
                <tr><td colspan="4" class="c muted">No entries yet.</td></tr>
            @endforelse
            <tr class="b"><td colspan="2">TOTAL</td><td class="r">{{ number_format($trial['debit'], 2) }}</td><td class="r">{{ number_format($trial['credit'], 2) }}</td></tr>
        </tbody>
    </table>
    <p>{{ round($trial['debit'] - $trial['credit'], 2) == 0 ? 'Balanced.' : 'NOT BALANCED: difference '.number_format($trial['debit'] - $trial['credit'], 2) }}</p>
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
