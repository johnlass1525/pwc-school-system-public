@extends('registrar::pdf.deped-layout')

@section('title', 'School Form 1 (SF 1) School Register')

@push('styles')
<style>
    body { font-size: 7px; }
    .grid th { font-size: 6.3px; }
    .grid td { font-size: 6.8px; height: 13px; }
</style>
@endpush

@section('content')
@php($h = $header)
<table class="plain">
    <tr>
        <td style="width: 70px;" rowspan="2">
            @if ($school['logo'] ?? null)<img src="{{ $school['logo'] }}" style="height: 44px;">@endif
        </td>
        <td class="c xl b" colspan="8">School Form 1 (SF 1) School Register</td>
    </tr>
    <tr><td class="c i sm" colspan="8">(This replaces Form 1, Master List &amp; STS Form 2-Family Background and Profile)</td></tr>
</table>
<table class="plain" style="margin: 4px 0;">
    <tr>
        <td class="r" style="width: 7%;">School ID</td><td class="u b" style="width: 10%;">{{ $h['school_id'] }}</td>
        <td class="r" style="width: 6%;">Region</td><td class="u b" style="width: 8%;">{{ $h['region'] }}</td>
        <td class="r" style="width: 6%;">Division</td><td class="u b" style="width: 14%;">{{ $h['division'] }}</td>
        <td class="r" style="width: 6%;">District</td><td class="u b" style="width: 14%;">{{ $h['district'] }}</td>
        <td></td>
    </tr>
    <tr>
        <td class="r">School Name</td><td class="u b" colspan="3">{{ $h['school'] }}</td>
        <td class="r">School Year</td><td class="u b">{{ $h['school_year'] }}</td>
        <td class="r">Grade Level</td><td class="u b">{{ $section->gradeLevel->name }}</td>
        <td>Section <span class="u b">&nbsp;{{ $section->name }}&nbsp;</span></td>
    </tr>
</table>

<table class="grid">
    <thead>
        <tr>
            <th rowspan="2" style="width: 62px;">LRN</th>
            <th rowspan="2" style="width: 120px;">NAME<br><span class="xs">(Last Name, First Name, Name Extension, Middle Name)</span></th>
            <th rowspan="2" style="width: 18px;">Sex<br>(M/F)</th>
            <th rowspan="2" style="width: 44px;">BIRTH DATE<br>(mm/dd/yyyy)</th>
            <th rowspan="2" style="width: 30px;">AGE as of 1st Friday June</th>
            <th rowspan="2" style="width: 44px;">MOTHER TONGUE</th>
            <th rowspan="2" style="width: 40px;">IP<br>(Ethnic Group)</th>
            <th rowspan="2" style="width: 44px;">RELIGION</th>
            <th colspan="4">ADDRESS</th>
            <th colspan="2">PARENTS</th>
            <th colspan="2">GUARDIAN<br><span class="xs">(if not Parent)</span></th>
            <th rowspan="2" style="width: 48px;">Contact Number of Parent or Guardian</th>
            <th rowspan="2" style="width: 50px;">REMARKS<br><span class="xs">(Please refer to the legend on last page)</span></th>
        </tr>
        <tr>
            <th style="width: 58px;">House # / Street / Sitio / Purok</th>
            <th style="width: 50px;">Barangay</th>
            <th style="width: 50px;">Municipality / City</th>
            <th style="width: 46px;">Province</th>
            <th style="width: 78px;">Father's Name<br><span class="xs">(Last Name, First Name, Middle Name)</span></th>
            <th style="width: 78px;">Mother's Maiden Name<br><span class="xs">(Last Name, First Name, Middle Name)</span></th>
            <th style="width: 66px;">Name</th>
            <th style="width: 36px;">Relation­ship</th>
        </tr>
    </thead>
    <tbody>
        @foreach (['male' => 'MALE', 'female' => 'FEMALE'] as $key => $label)
            @foreach ($$key as $l)
                <tr>
                    <td class="c">{{ $l['lrn'] }}</td>
                    <td>{{ $l['name'] }}</td>
                    <td class="c">{{ $l['sex'] }}</td>
                    <td class="c">{{ $l['birthdate'] }}</td>
                    <td class="c">{{ $l['age'] }}</td>
                    <td>{{ $l['mother_tongue'] }}</td>
                    <td>{{ $l['ethnic_group'] }}</td>
                    <td>{{ $l['religion'] }}</td>
                    <td>{{ $l['house_street'] }}</td>
                    <td>{{ $l['barangay'] }}</td>
                    <td>{{ $l['city'] }}</td>
                    <td>{{ $l['province'] }}</td>
                    <td>{{ $l['father'] }}</td>
                    <td>{{ $l['mother'] }}</td>
                    <td>{{ $l['guardian'] }}</td>
                    <td>{{ $l['relationship'] }}</td>
                    <td>{{ $l['contact'] }}</td>
                    <td class="c">{{ $l['remarks'] }}</td>
                </tr>
            @endforeach
            <tr class="shade">
                <td class="c b">{{ count($$key) }}</td>
                <td class="b">&lt;=== TOTAL {{ $label }}</td>
                <td colspan="16"></td>
            </tr>
        @endforeach
        <tr class="shade">
            <td class="c b">{{ count($learners) }}</td>
            <td class="b">&lt;=== COMBINED</td>
            <td colspan="16"></td>
        </tr>
    </tbody>
</table>

<table class="plain" style="margin-top: 8px;">
    <tr>
        <td style="width: 38%; vertical-align: top;">
            <table class="grid">
                <tr><th colspan="2">List and Code of Indicators under REMARKS column</th></tr>
                @foreach (config('deped.sf1_indicators') as $code => $meaning)
                    <tr><td class="c b" style="width: 40px;">{{ $code }}</td><td>{{ $meaning }}</td></tr>
                @endforeach
            </table>
        </td>
        <td style="width: 18%; vertical-align: top; padding-left: 10px;">
            <table class="grid">
                <tr><th>REGISTERED</th><th>BoSY</th><th>EoSY</th></tr>
                <tr><td>MALE</td><td class="c">{{ count($male) }}</td><td></td></tr>
                <tr><td>FEMALE</td><td class="c">{{ count($female) }}</td><td></td></tr>
                <tr><td class="b">TOTAL</td><td class="c b">{{ count($learners) }}</td><td></td></tr>
            </table>
        </td>
        <td style="width: 22%; vertical-align: top; text-align: center; padding-top: 6px;">
            Prepared by:<br><br><br>
            <span class="line b">{{ $section->adviser_name ?: ' ' }}</span><br>
            <span class="i xs">(Signature of Adviser over Printed Name)</span><br><br>
            BoSY Date: ____________ &nbsp; EoSY Date: ____________
        </td>
        <td style="width: 22%; vertical-align: top; text-align: center; padding-top: 6px;">
            Certified Correct:<br><br><br>
            <span class="line b">{{ $sign['head_name'] ?: ' ' }}</span><br>
            <span class="i xs">(Signature of School Head over Printed Name)</span><br><br>
            BoSY Date: ____________ &nbsp; EoSY Date: ____________
        </td>
    </tr>
</table>
<div class="xs i" style="margin-top: 4px;">School Form 1: Page ___ of ___ &nbsp;·&nbsp; Ages as of {{ $ageAsOf->format('F j, Y') }}. Printed from {{ $school['system_name'] ?? config('app.name') }} on {{ now()->format('m/d/Y') }}.</div>
@endsection
