@extends('registrar::pdf.layout')

@section('title', 'Curriculum Checklist')

@section('content')
    @php
        $fmtUnits = fn ($u) => rtrim(rtrim(number_format((float) $u, 1), '0'), '.');
        $fmtGrade = fn ($g) => $g === null ? '' : number_format((float) $g, $gradeDecimals ?? 2);
        $sign = app(\App\Modules\Registrar\Services\SignatoryService::class)->forStudent($student);
    @endphp

    @include('registrar::pdf.partials.header')

    <div class="doc-title">Curriculum Checklist</div>

    <table class="info">
        <tr>
            <td><span class="label">Name</span><br><span class="b">{{ $student->full_name }}</span></td>
            <td><span class="label">Student no.</span><br>{{ $student->student_no }}</td>
            <td><span class="label">Course</span><br>{{ $student->program?->code }}</td>
        </tr>
        <tr>
            <td colspan="2"><span class="label">Curriculum</span><br>{{ $curriculum->label }}</td>
            <td><span class="label">Units earned</span><br><span class="b">{{ $fmtUnits($totals['units_earned']) }} / {{ $fmtUnits($totals['units_required']) }}</span></td>
        </tr>
    </table>

    @foreach ($terms as $term)
        <table class="grid" style="margin-top: 10px; page-break-inside: avoid;">
            <thead>
                <tr><th colspan="6" style="text-align: left;">{{ $term['label'] }} <span class="muted">({{ $fmtUnits($term['units']) }} units)</span></th></tr>
                <tr>
                    <th style="width: 70px; text-align: left;">Code</th>
                    <th style="text-align: left;">Descriptive Title</th>
                    <th class="c" style="width: 38px;">Units</th>
                    <th style="width: 90px; text-align: left;">Prerequisite</th>
                    <th class="c" style="width: 42px;">Grade</th>
                    <th style="width: 120px; text-align: left;">Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($term['rows'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}@if ($row['taken_as'] ?? null)<br><span class="muted">taken as {{ $row['taken_as'] }}</span>@endif</td>
                        <td class="c">{{ $fmtUnits($row['units']) }}</td>
                        <td>{{ $row['prerequisites'] }}</td>
                        <td class="c b">{{ $fmtGrade($row['grade']) }}</td>
                        <td>
                            {{ $row['status'] === 'Not taken' ? '' : $row['status'] }}
                            @if ($row['term']) <span class="muted">({{ $row['term'] }})</span>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    @if ($others)
        <table class="grid" style="margin-top: 10px;">
            <thead>
                <tr><th colspan="4" style="text-align: left;">Other subjects taken (not in this curriculum)</th></tr>
            </thead>
            <tbody>
                @foreach ($others as $row)
                    <tr>
                        <td style="width: 70px;">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="c b" style="width: 42px;">{{ $fmtGrade($row['grade']) }}</td>
                        <td style="width: 160px;">{{ $row['status'] }} <span class="muted">({{ $row['term'] }})</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="sign">
        <tr>
            <td><span class="line">&nbsp;</span><br><span class="label">Evaluated by</span></td>
            <td><span class="line">{{ $sign['registrar_name'] ?: ' ' }}</span><br><span class="label">Registrar</span></td>
        </tr>
    </table>

    <p class="muted" style="margin-top: 12px;">For advising only; not a transcript. Printed {{ now()->format('F j, Y g:i A') }}.</p>
@endsection
