@extends('registrar::pdf.layout')
@section('title', 'Collection summary')
@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Collection summary</div>
    <p class="c">{{ $period }} · by {{ mb_strtolower($groupLabel) }}{{ $cashierName ? ' · Cashier: '.$cashierName : '' }}</p>
    <table class="grid">
        <thead><tr><th>{{ $groupLabel }}</th><th class="r">ORs</th>@foreach ($methods as $label)<th class="r">{{ $label }}</th>@endforeach<th class="r">Total</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
                <tr><td>{{ $row['label'] }}</td><td class="r">{{ $row['ors'] }}</td>@foreach ($methods as $key => $label)<td class="r">{{ $m($row['by_method'][$key]) }}</td>@endforeach<td class="r b">{{ $m($row['total']) }}</td></tr>
            @empty
                <tr><td colspan="{{ 3 + count($methods) }}" class="c muted">No collections in this period.</td></tr>
            @endforelse
            <tr class="b"><td>TOTAL</td><td class="r">{{ $total['ors'] }}</td>@foreach ($methods as $key => $label)<td class="r">{{ $m($total['by_method'][$key]) }}</td>@endforeach<td class="r">{{ $m($total['total']) }}</td></tr>
        </tbody>
    </table>
    @if ($cancelled)<p class="muted">Cancelled ORs not counted: {{ $cancelled }} ({{ $m($cancelled_amount) }}).</p>@endif
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
