@extends('registrar::pdf.layout')

@section('title', 'Personnel Data 201 File')

@push('styles')
    @include('hr::documents.employee-file-styles')
    <style>
        @page { margin: 36px 43px 48px; }
        body { margin: 0; font-size: 10.5px; }
        .efile-heading { margin-bottom: 1.5em; }
        .efile-fields, .efile-identity { page-break-inside: avoid; }
        .footer { bottom: -28px; border-top: 1px solid #a1a6ab; padding-top: 4px; }
    </style>
@endpush

@section('content')
    @isset($files)
        <div class="footer">Confidential &middot; Employee 201 Files</div>
        @foreach ($files as $file)
            @include('hr::documents.employee-file', [...$file, 'printed' => true])
            @unless ($loop->last)
                <div class="page-break"></div>
            @endunless
        @endforeach
    @else
        <div class="footer">Confidential &middot; Employee {{ $employee->employee_no }}</div>
        @include('hr::documents.employee-file', ['printed' => true])
    @endisset
@endsection
