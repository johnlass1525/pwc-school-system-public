@extends('registrar::pdf.layout')
@section('title', 'Payslips')
@section('content')
    @foreach ($lines as $line)
        @include('registrar::pdf.partials.header')
        @include('payroll::pdf.payslip-body', ['line' => $line, 'run' => $run])
        @if (! $loop->last)<div class="page-break"></div>@endif
    @endforeach
@endsection
