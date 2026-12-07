@extends('registrar::pdf.layout')

@section('title', 'Certificate of Enrollment')

@section('content')
    @include('registrar::pdf.partials.footer')
    @include('registrar::pdf.partials.header')

    <div class="doc-title" style="margin-top: 30px;">Certificate of Enrollment</div>

    <div class="cert-body">
        <p><strong>TO WHOM IT MAY CONCERN:</strong></p>

        <p>
            This is to certify that <strong>{{ mb_strtoupper(trim("{$student->first_name} {$student->middle_name} {$student->last_name} {$student->suffix}")) }}</strong>,
            with student number <strong>{{ $student->student_no }}</strong>@if ($student->lrn) and LRN <strong>{{ $student->lrn }}</strong>@endif,
            is officially enrolled in this institution as
            <strong>{{ $enrollment->gradeLevel->name }}</strong>@if ($enrollment->program) under <strong>{{ $enrollment->program->name }} ({{ $enrollment->program->code }})</strong>@endif
            for the <strong>{{ $enrollment->term->type === \App\Modules\Registrar\Enums\TermType::FullYear ? 'School Year' : $enrollment->term->type->getLabel().' of School Year' }} {{ $enrollment->term->schoolYear->name }}</strong>.
        </p>

        <p>
            This certification is issued upon the request of the above-named student
            @if ($issuance->purpose) for <strong>{{ $issuance->purpose }}</strong>@else <span>for whatever legal purpose it may serve</span>@endif.
        </p>

        <p>Issued this {{ $issuance->issued_at->format('jS') }} day of {{ $issuance->issued_at->format('F Y') }}.</p>
    </div>

    @php($sign = app(\App\Modules\Registrar\Services\SignatoryService::class)->forEnrollment($enrollment))
    <table class="sign">
        <tr>
            <td>&nbsp;</td>
            <td><span class="line">{{ $sign['registrar_name'] ?: ' ' }}</span><br><span class="label">Registrar</span></td>
        </tr>
    </table>
@endsection
