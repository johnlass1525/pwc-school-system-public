{{--
    Curriculum prospectus, laid out like the printed CHED prospectus. Used on the curriculum view page, and on
    Admission > Courses Curriculum with $curriculum and $labFees (subject id => hands-on / lab fee) given.
--}}
@php
    $p = app(\App\Modules\Registrar\Services\ProspectusService::class)->build($curriculum ?? $getRecord());
    $labFees ??= null;
    $peso = fn ($v) => (float) $v > 0 ? number_format((float) $v, 2) : '-';
    $c = $p['curriculum'];
    $n = fn ($v) => number_format((float) $v, 1);
@endphp

<div class="pros">
    <style>
        .pros { font-size: .85rem; }
        .pros-head { display: grid; grid-template-columns: 1fr 1fr; gap: .25rem 2rem; padding-bottom: .75rem; border-bottom: 1px solid rgba(127,127,127,.35); }
        .pros-head b { font-weight: 700; }
        .pros-year { text-align: center; font-weight: 700; font-size: 1rem; margin: 1.25rem 0 .25rem; }
        .pros-term { font-weight: 700; text-decoration: underline; margin: .75rem 0 .25rem; }
        .pros-term.center { text-align: center; text-decoration: none; }
        .pros table { width: 100%; border-collapse: collapse; }
        .pros th { font-size: .7rem; font-weight: 700; text-transform: uppercase; padding: .15rem .4rem; vertical-align: bottom; }
        .pros td { padding: .3rem .4rem; }
        .pros .num { text-align: right; width: 70px; }
        .pros .pre { width: 140px; text-align: right; }
        .pros .total td { font-weight: 700; font-size: .75rem; }
        .pros .academic { text-align: center; font-weight: 700; font-size: .75rem; padding-bottom: .5rem; }
        .pros .empty { opacity: .6; padding: 1rem 0; }
    </style>

    <div style="text-align:center; font-weight:700; letter-spacing:.05em; margin-bottom:.5rem;">{{ $p['department_line'] }}</div>
    <div class="pros-head">
        <div>Course: <b>{{ $c->program_title }}</b></div>
        <div>Major: <b>{{ mb_strtoupper($c->major ?? $c->program?->major ?? '') }}</b></div>
        <div>Curriculum Year : <b>{{ $c->curriculum_year ?? '-' }}</b></div>
        <div>{{ $c->reference ? "Reference: {$c->reference}" : '' }}</div>
    </div>

    @forelse ($p['years'] as $year)
        <div class="pros-year">{{ $year['label'] }}</div>

        @foreach ($year['terms'] as $term)
            <div class="pros-term {{ $term['centered'] ? 'center' : '' }}">{{ $term['label'] }}</div>
            <table>
                <thead>
                    <tr>
                        <th rowspan="2" style="text-align:left; width: 120px;">Subject code</th>
                        <th rowspan="2" style="text-align:left;">Subject title</th>
                        @if ($p['showTerm'])<th rowspan="2" style="text-align:center; width: 80px;">Term</th>@endif
                        <th colspan="2" style="text-align:center;">Hours</th>
                        <th colspan="2" style="text-align:center;">Units</th>
                        <th rowspan="2" class="pre">Pre-requisite</th>
                        @if ($labFees !== null)<th rowspan="2" class="num" style="width: 90px;">Lab fee</th>@endif
                    </tr>
                    <tr>
                        <th class="num">Lec.</th><th class="num">Lab.</th><th class="num">Lec.</th><th class="num">Lab.</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($term['subjects'] as $s)
                        <tr>
                            <td>{{ $s['code'] }}</td>
                            <td>{{ $s['name'] }}</td>
                            @if ($p['showTerm'])<td style="text-align:center;">{{ $s['term'] }}</td>@endif
                            <td class="num">{{ $n($s['lec_hours']) }}</td>
                            <td class="num">{{ $n($s['lab_hours']) }}</td>
                            <td class="num">{{ $n($s['lec_units']) }}</td>
                            <td class="num">{{ $n($s['lab_units']) }}</td>
                            <td class="pre">{{ $s['prerequisites'] }}</td>
                            @if ($labFees !== null)<td class="num">{{ $peso($labFees[$s['subject_id']] ?? 0) }}</td>@endif
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td></td>
                        <td style="text-align:right;">TOTAL</td>
                        @if ($p['showTerm'])<td></td>@endif
                        <td class="num">{{ $n($term['totals']['lec_hours']) }}</td>
                        <td class="num">{{ $n($term['totals']['lab_hours']) }}</td>
                        <td class="num">{{ $n($term['totals']['lec_units']) }}</td>
                        <td class="num">{{ $n($term['totals']['lab_units']) }}</td>
                        <td></td>
                        @if ($labFees !== null)<td class="num">{{ $peso(collect($term['subjects'])->sum(fn ($s) => $labFees[$s['subject_id']] ?? 0)) }}</td>@endif
                    </tr>
                </tbody>
            </table>
            <div class="academic">TOTAL ACADEMIC UNIT(S): {{ $n($term['totals']['units']) }}</div>
        @endforeach
    @empty
        <div class="empty">No subjects yet.@unless (isset($curriculum)) Click <b>Build curriculum</b> to add subjects per year and term.@endunless</div>
    @endforelse

    @if ($p['total_subjects'])
        <div class="academic" style="margin-top: 1rem; font-size: .85rem;">
            Total academic units for course {{ $c->program_title }}:
            <u>{{ $n($p['total_units']) }}, Lecture Unit = {{ $n($p['total_lec_units']) }}, Lab Unit = {{ $n($p['total_lab_units']) }}</u>
        </div>
    @endif

    @if ($p['electives'])
        <div class="academic" style="margin-top: 1rem;">:ELECTIVE SUBJECT LIST:</div>
        <table>
            @foreach ($p['electives'] as $slot => $options)
                <tr>
                    <td style="width: 160px; text-align: right; font-weight: 700; vertical-align: top;">{{ $slot }}</td>
                    <td>{{ $options }}</td>
                </tr>
            @endforeach
        </table>
    @endif
</div>
