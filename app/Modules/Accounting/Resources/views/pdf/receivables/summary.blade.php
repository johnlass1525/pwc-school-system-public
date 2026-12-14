@extends('registrar::pdf.layout')

@section('title', 'Receivables summary')

@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp
    @include('registrar::pdf.partials.header')

    <div class="doc-title">Receivables summary</div>
    <p class="c">{{ $heading }} · by {{ mb_strtolower($groupLabel) }} · as of {{ today()->format('F j, Y') }}</p>

    <table class="grid">
        <thead><tr>
            <th>{{ $groupLabel }}</th><th class="r">Accts</th><th class="r">Assessed</th><th class="r">Discounts</th><th class="r">Added charges</th>
            <th class="r">Net receivable</th><th class="r">Collected</th><th class="r">Balance</th><th class="r">Overdue</th><th class="r">%</th>
        </tr></thead>
        <tbody>
            @forelse ($groups as $g)
                <tr>
                    <td>{{ $groupLabel === 'Year / grade level' ? preg_replace('/^\d+ /', '', $g['label']) : $g['label'] }}</td>
                    <td class="r">{{ $g['accounts'] }}</td><td class="r">{{ $m($g['gross']) }}</td><td class="r">{{ $m($g['discounts']) }}</td>
                    <td class="r">{{ $m($g['charges']) }}</td><td class="r">{{ $m($g['receivable']) }}</td><td class="r">{{ $m($g['paid']) }}</td>
                    <td class="r">{{ $m($g['balance']) }}</td><td class="r">{{ $m($g['overdue']) }}</td><td class="r">{{ $g['collected_percent'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="c muted">No assessed accounts.</td></tr>
            @endforelse
            <tr class="b">
                <td>TOTAL</td><td class="r">{{ $total['accounts'] }}</td><td class="r">{{ $m($total['gross']) }}</td><td class="r">{{ $m($total['discounts']) }}</td>
                <td class="r">{{ $m($total['charges']) }}</td><td class="r">{{ $m($total['receivable']) }}</td><td class="r">{{ $m($total['paid']) }}</td>
                <td class="r">{{ $m($total['balance']) }}</td><td class="r">{{ $m($total['overdue']) }}</td><td class="r">{{ $total['collected_percent'] ?? '-' }}</td>
            </tr>
        </tbody>
    </table>

    <p class="b" style="margin-top: 12px;">Unpaid installments by days past due</p>
    <table class="grid">
        <thead><tr>@foreach ($buckets as $label)<th class="r">{{ $label }}</th>@endforeach<th class="r">Total</th></tr></thead>
        <tbody><tr>@foreach ($buckets as $key => $label)<td class="r">{{ $m($total['aging'][$key]) }}</td>@endforeach<td class="r b">{{ $m(array_sum($total['aging'])) }}</td></tr></tbody>
    </table>
    @if ($total['overpaid'] > 0)<p class="muted">Overpayments (credit balances, not in the balance): {{ $m($total['overpaid']) }}</p>@endif

    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos. Net receivable = assessed - discounts and scholarships + added charges.</div>
@endsection
