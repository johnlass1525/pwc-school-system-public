@extends('registrar::pdf.layout')
@section('title', '13th Month Pay '.$report['year'])
@section('content')
    @include('registrar::pdf.partials.header')
    <div class="doc-title">13th Month Pay {{ $report['year'] }}</div>
    <p class="c">{{ \App\Modules\Payroll\Services\ThirteenthMonthReportService::basis($report) }}</p>
    <div style="font-size: 8px">@include('payroll::thirteenth-month-table', ['report' => $report])</div>
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
