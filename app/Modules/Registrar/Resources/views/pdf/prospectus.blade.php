@extends('registrar::pdf.layout')

@section('title', 'Prospectus')

@section('content')
    @php
        $c = $curriculum;
        $n = fn ($v) => number_format((float) $v, 1);
    @endphp

    @include('registrar::pdf.partials.header')

    <div class="c b" style="margin: -6px 0 6px;">{{ $department_line }}</div>

    <table class="info" style="margin-bottom: 6px;">
        <tr>
            <td>Course: <span class="b">{{ $c->program_title }}</span></td>
            <td>Major: <span class="b">{{ mb_strtoupper($c->major ?? $c->program?->major ?? '') }}</span></td>
        </tr>
        <tr>
            <td>Curriculum Year : <span class="b">{{ $c->curriculum_year ?? '-' }}</span></td>
            <td>{{ $c->reference ? "Reference: {$c->reference}" : '' }}</td>
        </tr>
    </table>
    <div style="border-bottom: 1px solid #999; margin-bottom: 6px;"></div>

    @foreach ($years as $year)
        @foreach ($year['terms'] as $term)
            <div style="page-break-inside: avoid;">
                @if ($loop->first)
                    {{-- year heading stays on the same page as its first semester --}}
                    <div style="text-align:center; font-weight:bold; font-size: 12px; margin: 10px 0 4px;">{{ $year['label'] }}</div>
                @endif
                <div style="font-weight:bold; margin: 6px 0 2px; {{ $term['centered'] ? 'text-align:center;' : 'text-decoration: underline;' }}">{{ $term['label'] }}</div>
                <table>
                    <thead>
                        <tr style="font-size: 8.5px; font-weight: bold;">
                            <td rowspan="2" style="width: 75px; vertical-align: bottom;">SUBJECT CODE</td>
                            <td rowspan="2" style="vertical-align: bottom;">SUBJECT TITLE</td>
                            @if ($showTerm)<td rowspan="2" class="c" style="width: 50px; vertical-align: bottom;">TERM</td>@endif
                            <td colspan="2" class="c">HOURS</td>
                            <td colspan="2" class="c">UNITS</td>
                            <td rowspan="2" class="c" style="width: 80px; vertical-align: bottom;">PRE-REQUISITE</td>
                        </tr>
                        <tr style="font-size: 8.5px; font-weight: bold;">
                            <td class="r" style="width: 40px;">LEC.</td><td class="r" style="width: 40px;">LAB.</td>
                            <td class="r" style="width: 36px;">LEC.</td><td class="r" style="width: 36px;">LAB.</td>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($term['subjects'] as $s)
                            <tr>
                                <td>{{ $s['code'] }}</td>
                                <td>{{ $s['name'] }}</td>
                                @if ($showTerm)<td class="c">{{ $s['term'] }}</td>@endif
                                <td class="r">{{ $n($s['lec_hours']) }}</td>
                                <td class="r">{{ $n($s['lab_hours']) }}</td>
                                <td class="r">{{ $n($s['lec_units']) }}</td>
                                <td class="r">{{ $n($s['lab_units']) }}</td>
                                <td class="c">{{ $s['prerequisites'] }}</td>
                            </tr>
                        @endforeach
                        <tr style="font-weight: bold; font-size: 9px;">
                            <td></td>
                            <td class="r">TOTAL</td>
                            @if ($showTerm)<td></td>@endif
                            <td class="r">{{ $n($term['totals']['lec_hours']) }}</td>
                            <td class="r">{{ $n($term['totals']['lab_hours']) }}</td>
                            <td class="r">{{ $n($term['totals']['lec_units']) }}</td>
                            <td class="r">{{ $n($term['totals']['lab_units']) }}</td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
                <div class="c b" style="font-size: 9px; margin-bottom: 6px;">TOTAL ACADEMIC UNIT(S): {{ $n($term['totals']['units']) }}</div>
            </div>
        @endforeach
    @endforeach

    <p class="c b" style="margin-top: 10px;">
        Total academic units for course {{ $c->program_title }}:
        <u>{{ $n($total_units) }} ,Lecture Unit = {{ $n($total_lec_units) }}, Lab Unit={{ $n($total_lab_units) }}</u>
    </p>

    @if ($electives)
        <p class="c b" style="margin: 8px 0 4px;">:ELECTIVE SUBJECT LIST:</p>
        <table>
            @foreach ($electives as $slot => $options)
                <tr>
                    <td class="r b" style="width: 110px; vertical-align: top;">{{ $slot }}</td>
                    <td>{{ $options }}</td>
                </tr>
            @endforeach
        </table>
    @endif
@endsection
