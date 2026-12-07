@extends('registrar::pdf.layout')

@section('title', 'Certification of Grades')

@section('content')
    @php
        $card = app(\App\Modules\Registrar\Services\ReportCardService::class)->build($enrollment);
        $decimals = $card['usesPoints'] ? 2 : 0;
        $fmt = fn ($v) => $v === null ? '' : number_format((float) $v, $decimals);
        $term = $enrollment->term;
        $sign = app(\App\Modules\Registrar\Services\SignatoryService::class)->forEnrollment($enrollment);
    @endphp
    @include('registrar::pdf.partials.footer')
    @include('registrar::pdf.partials.header')

    <div class="doc-title" style="margin-top: 20px;">Certification of Grades</div>

    <div class="cert-body">
        <p><strong>TO WHOM IT MAY CONCERN:</strong></p>
        <p>
            This is to certify that <strong>{{ mb_strtoupper(trim("{$student->first_name} {$student->middle_name} {$student->last_name} {$student->suffix}")) }}</strong>,
            with student number <strong>{{ $student->student_no }}</strong>,
            @if ($enrollment->program) a <strong>{{ $enrollment->gradeLevel->name }}</strong> student of <strong>{{ $enrollment->program->name }} ({{ $enrollment->program->code }})</strong>,
            @else a <strong>{{ $enrollment->gradeLevel->name }}</strong> student, @endif
            obtained the following final grades for the <strong>{{ $term->type === \App\Modules\Registrar\Enums\TermType::FullYear ? 'School Year' : $term->type->getLabel().' of School Year' }} {{ $term->schoolYear->name }}</strong>:
        </p>
    </div>

    <table class="grid" style="margin-top: 6px;">
        <thead>
            <tr>
                <th style="text-align: left; width: 90px;">Code</th>
                <th style="text-align: left;">{{ $card['usesPoints'] ? 'Subject' : 'Learning Area' }}</th>
                @if ($card['usesPoints'])<th class="c" style="width: 45px;">Units</th>@endif
                <th class="c" style="width: 70px;">Final Grade</th>
                <th class="c" style="width: 70px;">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($card['rows'] as $row)
                <tr>
                    <td>{{ $row['code'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    @if ($card['usesPoints'])<td class="c">{{ number_format($row['units'], 1) }}</td>@endif
                    <td class="c b">{{ $fmt($row['final']) }}</td>
                    <td class="c">{{ $row['remark'] }}</td>
                </tr>
            @endforeach
            <tr>
                <td class="r b" colspan="{{ $card['usesPoints'] ? 3 : 2 }}">{{ $card['averageLabel'] }}</td>
                <td class="c b">{{ $card['average'] === null ? '' : number_format($card['average'], $decimals) }}</td>
                <td class="c">{{ $card['descriptor'] }}</td>
            </tr>
        </tbody>
    </table>

    <div class="cert-body">
        <p>
            This certification is issued upon the request of the above-named student
            @if ($issuance->purpose) for <strong>{{ $issuance->purpose }}</strong>@else <span>for whatever legal purpose it may serve</span>@endif.
        </p>
        <p>Issued this {{ $issuance->issued_at->format('jS') }} day of {{ $issuance->issued_at->format('F Y') }}.</p>
    </div>

    <table class="sign">
        <tr>
            <td>&nbsp;</td>
            <td><span class="line">{{ $sign['registrar_name'] ?: ' ' }}</span><br><span class="label">Registrar</span></td>
        </tr>
    </table>
@endsection
