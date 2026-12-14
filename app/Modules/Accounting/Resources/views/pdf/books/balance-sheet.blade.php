@extends('registrar::pdf.layout')
@section('title', 'Balance sheet')
@section('content')
    @php $b = fn ($v) => number_format((float) $v, 2); $amt = fn ($row) => $row['signed'] < 0 ? '('.number_format((float) $row['amount'], 2).')' : number_format((float) $row['amount'], 2); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Balance sheet</div>
    <p class="c">As of {{ \Illuminate\Support\Carbon::parse($asOf)->format('F j, Y') }}</p>
    <table class="grid" style="width: 80%; margin: 0 auto;">
        <tbody>
            <tr class="b"><td colspan="2">ASSETS</td></tr>
            @foreach ($sheet['asset'] as $row)
                <tr><td style="padding-left: 18px;">{{ $row['account']->name }}</td><td class="r" style="width: 28%;">{{ $amt($row) }}</td></tr>
            @endforeach
            <tr class="b"><td>Total assets</td><td class="r">{{ $b($sheet['total_asset']) }}</td></tr>
            <tr class="b"><td colspan="2">LIABILITIES</td></tr>
            @forelse ($sheet['liability'] as $row)
                <tr><td style="padding-left: 18px;">{{ $row['account']->name }}</td><td class="r">{{ $amt($row) }}</td></tr>
            @empty
                <tr><td colspan="2" class="muted" style="padding-left: 18px;">None</td></tr>
            @endforelse
            <tr class="b"><td>Total liabilities</td><td class="r">{{ $b($sheet['total_liability']) }}</td></tr>
            <tr class="b"><td colspan="2">EQUITY</td></tr>
            @foreach ($sheet['equity'] as $row)
                <tr><td style="padding-left: 18px;">{{ $row['account']->name }}</td><td class="r">{{ $amt($row) }}</td></tr>
            @endforeach
            <tr><td style="padding-left: 18px;">Net income to date</td><td class="r">{{ $b($sheet['net_income']) }}</td></tr>
            <tr class="b"><td>Total equity</td><td class="r">{{ $b($sheet['total_equity']) }}</td></tr>
            <tr class="b"><td>TOTAL LIABILITIES AND EQUITY</td><td class="r">{{ $b($sheet['total_liability'] + $sheet['total_equity']) }}</td></tr>
        </tbody>
    </table>
    <p class="c">{{ $sheet['balanced'] ? 'Assets = liabilities + equity.' : 'OUT OF BALANCE.' }}</p>
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
