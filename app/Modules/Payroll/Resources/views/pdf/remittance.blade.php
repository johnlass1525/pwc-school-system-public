@extends('registrar::pdf.layout')
@section('title', $report['title'])
@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">{{ $report['title'] }}</div>
    <p class="c">{{ $report['period'] }} · posted payroll</p>
    @include('payroll::remittance-table', ['report' => $report])
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
