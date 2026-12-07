@extends('registrar::pdf.deped-layout')

@php
    $titles = [
        'es' => ['Learner Permanent Academic Record for Elementary School (SF10-ES)', 'ES'],
        'jhs' => ['Learner Permanent Record for Junior High School (SF10-JHS)', 'JHS'],
        'shs' => ['Learner Permanent Academic Record for Senior High School (SF10-SHS)', 'SHS'],
    ];
    [$title, $code] = $titles[$level];
    $s = $student;
    $el = $eligibility;
    $box = fn (bool $on) => '<span class="check">'.($on ? '&#10003;' : '&nbsp;').'</span>';
    $fmt = fn ($v) => $v === null ? '' : number_format((float) $v, 0);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('m/d/Y') : '';
@endphp

@section('title', $title)

@section('content')
<table class="plain">
    <tr>
        <td style="width: 60px;">@if ($school['logo'] ?? null)<img src="{{ $school['logo'] }}" style="height: 48px;">@endif</td>
        <td class="c">
            Republic of the Philippines<br>
            <span class="b">Department of Education</span><br>
            <span class="b lg">{{ $title }}</span><br>
            <span class="i sm">(Formerly Form 137)</span>
        </td>
        <td style="width: 60px;" class="r sm i">SF10-{{ $code }}</td>
    </tr>
</table>

<div class="bar">LEARNER'S INFORMATION</div>
<table class="plain" style="font-size: 8.5px;">
    <tr>
        <td style="width: 12%;">LAST NAME:</td><td class="u b" style="width: 22%;">{{ mb_strtoupper($s->last_name) }}</td>
        <td class="r" style="width: 11%;">FIRST NAME:</td><td class="u b" style="width: 22%;">{{ mb_strtoupper($s->first_name) }}</td>
        <td class="r" style="width: 11%;">NAME EXTN.:</td><td class="u b" style="width: 6%;">{{ $s->suffix }}</td>
        <td class="r" style="width: 8%;">MIDDLE:</td><td class="u b">{{ mb_strtoupper((string) $s->middle_name) }}</td>
    </tr>
    <tr>
        <td>LRN:</td><td class="u b">{{ $s->lrn }}</td>
        <td class="r">Birthdate:</td><td class="u">{{ $s->birthdate?->format('m/d/Y') }}</td>
        <td class="r">Sex:</td><td class="u">{{ $s->sex?->getLabel() }}</td>
        @if ($level === 'shs')
            <td class="r" colspan="1">Admitted:</td><td class="u">{{ $date($el['admitted_on']) }}</td>
        @else
            <td colspan="2"></td>
        @endif
    </tr>
</table>

@if ($level === 'es')
    <div class="bar">ELIGIBILITY FOR ELEMENTARY SCHOOL ENROLMENT</div>
    <div class="box">
        Credential presented for Grade 1: &nbsp; {!! $box($el['kinder']) !!} Kinder Progress Report &nbsp;&nbsp; {!! $box(false) !!} ECCD Checklist &nbsp;&nbsp; {!! $box(false) !!} Kindergarten Certificate of Completion
        <table class="plain" style="margin-top: 3px;">
            <tr>
                <td style="width: 14%;">Name of School:</td><td class="u" style="width: 36%;">{{ $el['kinder'] && ! filled($s->last_school) ? $school['name'] : $s->last_school }}</td>
                <td class="r" style="width: 10%;">School ID:</td><td class="u" style="width: 12%;">{{ $el['kinder'] && ! filled($s->last_school) ? $school['deped_school_id'] : $s->last_school_deped_id }}</td>
                <td class="r" style="width: 8%;">Address:</td><td class="u">{{ $el['kinder'] && ! filled($s->last_school) ? $school['address'] : $s->last_school_address }}</td>
            </tr>
        </table>
        <div style="margin-top: 3px;">Others: {!! $box(false) !!} PEPT Passer &nbsp; Rating: ______ &nbsp;&nbsp; Date of Examination/Assessment: __________ &nbsp;&nbsp; {!! $box(false) !!} Others (Pls. Specify): ______________</div>
    </div>
@else
    <div class="bar">ELIGIBILITY FOR {{ $level === 'jhs' ? 'JHS' : 'SHS' }} ENROLMENT</div>
    <div class="box">
        {!! $box($el['completer']) !!} {{ $level === 'jhs' ? 'Elementary School Completer' : 'Junior High School Completer' }}
        &nbsp;&nbsp; General Average: <span class="u b">&nbsp;{{ $el['average'] !== null ? number_format((float) $el['average'], 2) : '' }}&nbsp;</span>
        &nbsp;&nbsp; Citation (If Any): ________________
        @if ($level === 'shs')&nbsp;&nbsp; Date of Graduation/Completion: <span class="u">&nbsp;{{ $date($el['completed_on']) }}&nbsp;</span>@endif
        <table class="plain" style="margin-top: 3px;">
            <tr>
                <td style="width: 14%;">Name of School:</td><td class="u" style="width: 36%;">{{ $el['school'] }}</td>
                <td class="r" style="width: 10%;">School ID:</td><td class="u" style="width: 12%;">{{ $el['school_id'] }}</td>
                <td class="r" style="width: 8%;">Address:</td><td class="u">{{ $el['school_address'] }}</td>
            </tr>
        </table>
        <div style="margin-top: 3px;">Other Credential Presented: {!! $box(false) !!} PEPT Passer &nbsp; Rating: ______ &nbsp;&nbsp; {!! $box(false) !!} ALS A &amp; E Passer &nbsp; Rating: ______ &nbsp;&nbsp; {!! $box(false) !!} Others (Pls. Specify): ______________</div>
        <div>Date of Examination/Assessment (mm/dd/yyyy): ____________ &nbsp;&nbsp; Name and Address of Testing Center: ______________________________</div>
    </div>
@endif

<div class="bar">SCHOLASTIC RECORD</div>
@forelse ($records as $r)
    @php($e = $r['enrollment'])
    @php($h = $r['header'])
    @if ($level === 'shs')
        @foreach ($r['semesters'] as $semester)
            <div class="box" style="page-break-inside: avoid;">
                <table class="plain" style="font-size: 8px;">
                    <tr>
                        <td style="width: 8%;">SCHOOL:</td><td class="u" style="width: 36%;">{{ $h['school'] }}</td>
                        <td class="r" style="width: 9%;">SCHOOL ID:</td><td class="u" style="width: 10%;">{{ $h['school_id'] }}</td>
                        <td class="r" style="width: 10%;">GRADE LEVEL:</td><td class="u" style="width: 8%;">{{ $e->gradeLevel->name }}</td>
                        <td class="r" style="width: 5%;">SY:</td><td class="u">{{ $h['school_year'] }}</td>
                    </tr>
                    <tr>
                        <td>SEM:</td><td class="u">{{ $semester['label'] }}</td>
                        <td class="r">TRACK/STRAND:</td><td class="u" colspan="3">{{ $e->program?->name }}</td>
                        <td class="r">SECTION:</td><td class="u">{{ $e->section?->name }}</td>
                    </tr>
                </table>
                @php($quarters = array_keys($r['periods']))
                <table class="grid" style="margin-top: 3px;">
                    <tr>
                        <th rowspan="2" style="width: 15%;">Indicate if Subject is CORE, APPLIED, or SPECIALIZED</th>
                        <th rowspan="2">SUBJECTS</th>
                        <th colspan="{{ count($quarters) }}">Quarter</th>
                        <th rowspan="2" style="width: 11%;">SEM FINAL GRADE</th>
                        <th rowspan="2" style="width: 11%;">ACTION TAKEN</th>
                    </tr>
                    <tr>@foreach ($quarters as $i => $q)<th style="width: 7%;">{{ $i === 0 ? '1st' : '2nd' }}</th>@endforeach</tr>
                    @forelse ($semester['rows'] as $row)
                        <tr>
                            <td class="c">{{ $row['type'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            @foreach ($quarters as $q)<td class="c">{{ $fmt($row['grades'][$q] ?? null) }}</td>@endforeach
                            <td class="c b">{{ $fmt($row['final']) }}</td>
                            <td class="c">{{ $row['remark'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($quarters) + 4 }}" class="c i">No subjects this semester.</td></tr>
                    @endforelse
                    <tr>
                        <td colspan="{{ count($quarters) + 2 }}" class="r b">General Ave. for the Semester:</td>
                        <td class="c b">{{ $fmt($semester['average']) }}</td>
                        <td></td>
                    </tr>
                </table>
                <table class="plain" style="margin-top: 4px; font-size: 7.5px;">
                    <tr>
                        <td style="width: 9%;">REMARKS:</td><td class="u" colspan="5"></td>
                    </tr>
                    <tr>
                        <td colspan="2" style="padding-top: 10px;">Prepared by:</td>
                        <td colspan="2" style="padding-top: 10px;">Certified True and Correct:</td>
                        <td colspan="2" style="padding-top: 10px;">Date Checked (MM/DD/YYYY):</td>
                    </tr>
                    <tr>
                        <td colspan="2" class="c" style="padding-top: 12px;"><span class="line">{{ mb_strtoupper((string) $r['adviser']) ?: ' ' }}</span><br><span class="xs">Signature of Adviser over Printed Name</span></td>
                        <td colspan="2" class="c" style="padding-top: 12px;"><span class="line">{{ mb_strtoupper((string) ($r['sign']['head_name'] ?? '')) ?: ' ' }}</span><br><span class="xs">Signature of Authorized Person over Printed Name, Designation</span></td>
                        <td colspan="2" class="c" style="padding-top: 12px;"><span class="line">&nbsp;</span></td>
                    </tr>
                </table>
                @include('registrar::pdf.partials.deped-remedial', ['shs' => true])
            </div>
        @endforeach
    @else
        <div class="box" style="page-break-inside: avoid;">
            <table class="plain" style="font-size: 8px;">
                <tr>
                    <td style="width: 7%;">School:</td><td class="u" style="width: 33%;">{{ $h['school'] }}</td>
                    <td class="r" style="width: 9%;">School ID:</td><td class="u" style="width: 10%;">{{ $h['school_id'] }}</td>
                    <td class="r" style="width: 7%;">District:</td><td class="u" style="width: 12%;">{{ $h['district'] }}</td>
                    <td class="r" style="width: 7%;">Division:</td><td class="u">{{ $h['division'] }}</td>
                </tr>
                <tr>
                    <td>Region:</td><td class="u">{{ $h['region'] }}</td>
                    <td class="r">Classified as Grade:</td><td class="u">{{ preg_replace('/^Grade\s+/', '', $e->gradeLevel->name) }}</td>
                    <td class="r">Section:</td><td class="u">{{ $e->section?->name }}</td>
                    <td class="r">School Year:</td><td class="u">{{ $h['school_year'] }}</td>
                </tr>
                <tr>
                    <td colspan="2">Name of Adviser/Teacher: <span class="u">&nbsp;{{ $r['adviser'] }}&nbsp;</span></td>
                    <td class="r" colspan="2">Signature:</td><td class="u" colspan="4"></td>
                </tr>
            </table>
            <div style="margin-top: 3px;">
                @include('registrar::pdf.partials.deped-grades', ['record' => $r, 'quarterLabel' => 'Quarterly Rating', 'finalLabel' => 'FINAL RATING'])
            </div>
            @include('registrar::pdf.partials.deped-remedial', ['shs' => false])
        </div>
    @endif
@empty
    <div class="box c i">No school year recorded in this school yet.</div>
@endforelse

@if ($level === 'shs')
    <div class="box" style="page-break-inside: avoid;">
        <table class="plain">
            <tr>
                <td style="width: 22%;">Track/Strand Accomplished:</td><td class="u b" style="width: 38%;">{{ $shsTrack }}</td>
                <td class="r" style="width: 20%;">SHS General Average:</td><td class="u b">{{ $fmt($records->pluck('average')->filter()->avg()) }}</td>
            </tr>
            <tr>
                <td>Awards/Honors Received:</td><td class="u"></td>
                <td class="r">Date of SHS Graduation:</td><td class="u"></td>
            </tr>
        </table>
    </div>
@endif

<div class="bar">CERTIFICATION</div>
<div class="box" style="page-break-inside: avoid; font-size: 8.5px; line-height: 1.6;">
    I CERTIFY that this is a true record of <span class="u b">&nbsp;{{ \App\Modules\Registrar\Services\SchoolFormService::learnerName($s) }}&nbsp;</span>
    with LRN <span class="u b">&nbsp;{{ $s->lrn }}&nbsp;</span>
    @if ($level !== 'shs')and that he/she is eligible for admission to <span class="u b">&nbsp;{{ $nextGrade ?? '__________' }}&nbsp;</span>.@else.@endif
    <table class="plain" style="margin-top: 6px;">
        <tr>
            <td style="width: 14%;">Name of School:</td><td class="u" style="width: 36%;">{{ $school['name'] }}</td>
            <td class="r" style="width: 10%;">School ID:</td><td class="u" style="width: 12%;">{{ $school['deped_school_id'] }}</td>
            <td class="r" style="width: 16%;">Last School Year Attended:</td><td class="u">{{ $lastSchoolYear }}</td>
        </tr>
    </table>
    <table class="plain" style="margin-top: 16px;">
        <tr>
            <td class="c" style="width: 30%;"><span class="line">{{ now()->format('m/d/Y') }}</span><br><span class="xs">Date</span></td>
            <td class="c" style="width: 40%;"><span class="line b">{{ mb_strtoupper((string) ($sign['head_name'] ?? '')) ?: ' ' }}</span><br><span class="xs">Signature of {{ $sign['head_title'] ?? 'Principal' }}/School Head over Printed Name</span></td>
            <td class="c sm i" style="width: 30%;">(Affix School Seal here)</td>
        </tr>
    </table>
</div>
<div class="xs i">May add Certification box if needed. Printed from {{ $school['system_name'] ?? config('app.name') }} on {{ now()->format('m/d/Y') }}.</div>
@endsection
