@extends('registrar::pdf.layout')

@section('title', 'Certificate of Good Moral Character')

@section('content')
    @include('registrar::pdf.partials.footer')
    @include('registrar::pdf.partials.header')

    <div class="doc-title" style="margin-top: 30px;">Certificate of Good Moral Character</div>

    @php
        $latest = $student->enrollments()->with(['term.schoolYear', 'gradeLevel'])->get()
            ->sortByDesc(fn ($e) => [$e->term->schoolYear->starts_on->timestamp, $e->term_id])->first();
        $sign = app(\App\Modules\Registrar\Services\SignatoryService::class)->forStudent($student);
    @endphp

    <div class="cert-body">
        <p><strong>TO WHOM IT MAY CONCERN:</strong></p>

        <p>
            This is to certify that <strong>{{ mb_strtoupper(trim("{$student->first_name} {$student->middle_name} {$student->last_name} {$student->suffix}")) }}</strong>,
            with student number <strong>{{ $student->student_no }}</strong>,
            @if ($latest)
                {{ $student->status->value === 'active' ? 'is a bona fide student' : 'was a bona fide student' }} of this institution,
                last enrolled as <strong>{{ $latest->gradeLevel->name }}</strong> in School Year <strong>{{ $latest->term->schoolYear->name }}</strong>.
            @else
                is a bona fide student of this institution.
            @endif
        </p>

        <p>
            Based on the records of this office, {{ $student->sex->value === 'female' ? 'she' : 'he' }} has not been subjected to any
            disciplinary action and is known to be of good moral character.
        </p>

        <p>
            This certification is issued upon the request of the above-named student
            @if ($issuance->purpose) for <strong>{{ $issuance->purpose }}</strong>@else <span>for whatever legal purpose it may serve</span>@endif.
        </p>

        <p>Issued this {{ $issuance->issued_at->format('jS') }} day of {{ $issuance->issued_at->format('F Y') }}.</p>
    </div>

    <table class="sign">
        <tr>
            <td><span class="line">{{ $sign['head_name'] ?: ' ' }}</span><br><span class="label">{{ $sign['head_title'] }}</span></td>
            <td><span class="line">{{ $sign['registrar_name'] ?: ' ' }}</span><br><span class="label">Registrar</span></td>
        </tr>
    </table>
@endsection
