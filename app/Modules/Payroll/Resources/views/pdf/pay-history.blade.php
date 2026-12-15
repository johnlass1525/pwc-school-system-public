@extends('registrar::pdf.layout')
@section('title', 'Pay history')
@section('content')
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Pay history: earnings and deductions</div>
    <p class="c">{{ $view === 'item' ? 'By item' : 'By employee' }} · {{ $report['period'] }} · posted payroll and drafts (marked draft)</p>
    <style>tr.group td { background: #f2f2f2; font-weight: bold; } .muted { color: #666; }</style>
    <div style="font-size: 7pt;">
        @include('payroll::pay-history-tables', ['view' => $view, 'report' => $report])
    </div>
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
