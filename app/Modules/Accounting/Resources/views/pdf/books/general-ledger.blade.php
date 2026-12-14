@extends('registrar::pdf.layout')
@section('title', 'General ledger')
@section('content')
    @php $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : ''; $b = fn ($v) => number_format((float) $v, 2); $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('m/d/Y'); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">General ledger</div>
    <p class="c"><b>{{ $ledger['account']->label() }}</b><br>{{ \Illuminate\Support\Carbon::parse($from)->format('F j, Y') }} to {{ \Illuminate\Support\Carbon::parse($to)->format('F j, Y') }} · {{ $ledger['account']->isDebitNormal() ? 'debit' : 'credit' }} balance</p>
    <table class="grid">
        <thead><tr><th style="width: 10%;">Date</th><th style="width: 13%;">Entry no.</th><th>Particulars</th><th style="width: 12%;">Reference</th><th class="r" style="width: 12%;">Debit</th><th class="r" style="width: 12%;">Credit</th><th class="r" style="width: 13%;">Balance</th></tr></thead>
        <tbody>
            <tr class="b"><td>{{ $day($from) }}</td><td></td><td>Opening balance</td><td></td><td></td><td></td><td class="r">{{ $b($ledger['opening']) }}</td></tr>
            @forelse ($ledger['rows'] as $row)
                <tr>
                    <td>{{ $row['date']->format('m/d/Y') }}</td><td>{{ $row['entry_no'] }}</td>
                    <td>{{ $row['description'] }}{{ $row['memo'] ? ' - '.$row['memo'] : '' }}</td><td>{{ $row['reference'] }}</td>
                    <td class="r">{{ $m($row['debit']) }}</td><td class="r">{{ $m($row['credit']) }}</td><td class="r">{{ $b($row['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="c muted">No entries in this period.</td></tr>
            @endforelse
            <tr class="b"><td colspan="4">TOTALS / CLOSING BALANCE</td><td class="r">{{ $b($ledger['debit']) }}</td><td class="r">{{ $b($ledger['credit']) }}</td><td class="r">{{ $b($ledger['closing']) }}</td></tr>
        </tbody>
    </table>
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
