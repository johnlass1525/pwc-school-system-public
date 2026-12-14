@extends('registrar::pdf.layout')

@section('title', 'Residency Status')

@section('content')
    @php
        $units = fn ($u) => number_format((float) $u, 1);
        $credit = fn ($u) => rtrim(rtrim(number_format((float) $u, 2), '0'), '.');
    @endphp

    @include('registrar::pdf.partials.header')

    <table style="width: 100%; margin-top: 10px;">
        <tr>
            <td style="width: 70px;">Student:</td>
            <td class="b">{{ collect([$student->first_name, $student->middle_name, $student->last_name, $student->suffix])->filter()->implode(' ') }}</td>
            <td style="width: 50px;">Year:</td>
            <td class="b" style="width: 110px;">{{ $year ?? '-' }}</td>
        </tr>
        <tr>
            <td>Course:</td>
            <td class="b">{{ $course ?? '-' }}@if ($curriculum_year) ({{ $curriculum_year }})@endif</td>
            <td>@unless ($hideGwa){{ $uses_points ? 'GWA:' : 'Average:' }}@endunless</td>
            <td class="b">@unless ($hideGwa){{ $gwa === null ? '-' : number_format($gwa, $uses_points ? 2 : 0) }}@endunless</td>
        </tr>
        @unless ($hideUnits)
            <tr>
                <td colspan="2">Total units required for this course : <b>{{ $units_required === null ? '-' : $units($units_required) }}</b></td>
                <td colspan="2">Total units taken : <b>{{ $units($credit_earned) }}</b></td>
            </tr>
        @endunless
    </table>

    <table style="width: 100%; margin-top: 12px; border-collapse: collapse;">
        <thead>
            <tr>
                <th style="width: 110px; text-align: left;">SUBJECT CODE</th>
                <th style="text-align: left;">SUBJECT DESCRIPTION</th>
                <th class="c" style="width: 100px;">CREDITS EARNED</th>
                <th class="c" style="width: 60px;">GRADE</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($terms as $term)
                <tr><td colspan="4" class="b" style="text-decoration: underline; padding-top: 4px;">{{ str_replace(',SY', ', SY', preg_replace('/^[^\/]*\//', '', $term['label'])) }}</td></tr>
                @foreach ($term['rows'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="c">{{ $credit($row['credit']) }}</td>
                        <td class="c">{{ $row['grade'] }}</td>
                    </tr>
                @endforeach
                @unless ($hideUnits)
                    <tr><td></td><td colspan="2"><i>Total units completed for this semester : <b>{{ $units($term['units_completed']) }}</b></i></td><td></td></tr>
                @endunless
            @empty
                <tr><td colspan="4" class="muted">No subjects taken in this school yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p style="margin-top: 18px;">REMARKS : {{ $remarks }}</p>

    <table style="width: 100%; margin-top: 6px;">
        <tr>
            <td style="vertical-align: bottom; font-size: 9px;">Printed by: {{ $printedBy }}</td>
            <td class="c" style="width: 200px;"><b>{{ $sign['registrar_name'] ?: '-' }}</b><br>University Registrar</td>
        </tr>
    </table>
@endsection
