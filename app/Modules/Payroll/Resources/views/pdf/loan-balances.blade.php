@extends('registrar::pdf.layout')
@section('title', 'Loan balances')
@section('content')
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Loan balances</div>
    <p class="c">{{ $filterLabel }} · as of {{ now()->format('F j, Y') }} · posted payroll</p>
    @include('payroll::loan-balances-table', ['report' => $report, 'history' => $history])
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
