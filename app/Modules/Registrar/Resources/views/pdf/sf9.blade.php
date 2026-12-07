@extends('registrar::pdf.deped-layout')

@section('title', 'School Form 9 (SF9) Learner\'s Progress Report Card')

@push('styles')
<style>
    body { font-size: 8.5px; }
    .grid td { height: 14px; }
    .att th, .att td { font-size: 7.5px; text-align: center; }
    .values td { font-size: 7.5px; }
</style>
@endpush

@section('content')
@foreach ($cards as $card)
    @php
        $e = $card['enrollment'];
        $s = $card['student'];
        $h = $card['header'];
        $shs = $card['level'] === 'shs';
        $levelCode = ['es' => 'ES', 'jhs' => 'JHS', 'shs' => 'SHS'][$card['level']] ?? '';
        $quarterCount = count($card['periods']) === 2 ? 4 : count($card['periods']);
    @endphp

    {{-- Outside: attendance and parent's signature | the cover --}}
    <table>
        <tr>
            <td class="panel">
                <div class="bar">REPORT ON ATTENDANCE</div>
                <table class="grid att">
                    <tr>
                        <th style="width: 22%;"></th>
                        @foreach ($card['months'] as $m)<th>{{ $m }}</th>@endforeach
                        <th>Total</th>
                    </tr>
                    @foreach (['No. of school days', 'No. of days present', 'No. of days absent'] as $label)
                        <tr style="height: 26px;">
                            <td style="text-align: left;">{{ $label }}</td>
                            @foreach ($card['months'] as $m)<td></td>@endforeach
                            <td></td>
                        </tr>
                    @endforeach
                </table>

                <div class="bar" style="margin-top: 16px;">PARENT / GUARDIAN'S SIGNATURE</div>
                <table class="plain">
                    @foreach (['1st', '2nd', '3rd', '4th'] as $q)
                        <tr><td style="width: 26%; padding-top: 16px;">{{ $q }} Quarter</td><td class="u"></td></tr>
                    @endforeach
                </table>
            </td>
            <td class="panel">
                <div class="r sm i">School Form 9 - {{ $levelCode }}</div>
                <table class="plain">
                    <tr>
                        <td style="width: 54px;">@if ($school['logo'] ?? null)<img src="{{ $school['logo'] }}" style="height: 46px;">@endif</td>
                        <td class="c">
                            Republic of the Philippines<br>
                            <span class="b">DEPARTMENT OF EDUCATION</span><br>
                            Region {{ $h['region'] }} &nbsp;·&nbsp; Division of {{ $h['division'] }}@if ($h['district']) &nbsp;·&nbsp; District {{ $h['district'] }}@endif<br>
                            <span class="b lg">{{ mb_strtoupper($h['school']) }}</span><br>
                            <span class="sm">School ID: {{ $h['school_id'] }}</span>
                        </td>
                        <td style="width: 54px;"></td>
                    </tr>
                </table>
                <div class="c b xl" style="margin: 8px 0;">LEARNER'S PROGRESS REPORT CARD</div>
                <table class="plain" style="font-size: 9px;">
                    <tr><td style="width: 18%;">Name:</td><td class="u b" colspan="5">{{ \App\Modules\Registrar\Services\SchoolFormService::learnerName($s) }}</td></tr>
                    <tr>
                        <td>LRN:</td><td class="u" style="width: 30%;">{{ $s->lrn }}</td>
                        <td class="r" style="width: 10%;">Age:</td><td class="u" style="width: 12%;">{{ $card['age'] }}</td>
                        <td class="r" style="width: 10%;">Sex:</td><td class="u">{{ $s->sex?->getLabel() }}</td>
                    </tr>
                    <tr>
                        <td>Grade:</td><td class="u">{{ $e->gradeLevel->name }}</td>
                        <td class="r">Section:</td><td class="u" colspan="3">{{ $e->section?->name }}</td>
                    </tr>
                    <tr>
                        <td>School Year:</td><td class="u">{{ $h['school_year'] }}</td>
                        @if ($shs)
                            <td class="r" colspan="2">Track/Strand:</td><td class="u" colspan="2">{{ $e->program?->name }}</td>
                        @else
                            <td colspan="4"></td>
                        @endif
                    </tr>
                </table>
                <div style="margin: 10px 0 4px; font-size: 9px;">Dear Parent:</div>
                <div style="text-indent: 24px; font-size: 9px; line-height: 1.5; text-align: justify;">
                    This report card shows the ability and progress your child has made in the different learning areas as well as his/her core values.
                </div>
                <div style="text-indent: 24px; font-size: 9px; line-height: 1.5;">
                    The school welcomes you should you desire to know more about your child's progress.
                </div>
                <table class="plain" style="margin-top: 18px;">
                    <tr>
                        <td class="c" style="width: 50%;"><span class="line b">{{ mb_strtoupper((string) ($card['sign']['head_name'] ?? '')) ?: ' ' }}</span><br><span class="sm">{{ $card['sign']['head_title'] ?? 'Principal' }}</span></td>
                        <td class="c"><span class="line b">{{ mb_strtoupper((string) $card['adviser']) ?: ' ' }}</span><br><span class="sm">Teacher</span></td>
                    </tr>
                </table>

                <div class="bar" style="margin-top: 12px;">Certificate of Transfer</div>
                <table class="plain" style="font-size: 8.5px;">
                    <tr><td style="width: 24%;">Admitted to Grade:</td><td class="u" style="width: 26%;"></td><td class="r" style="width: 14%;">Section:</td><td class="u"></td></tr>
                    <tr><td colspan="2">Eligibility for Admission to Grade:</td><td class="u" colspan="2"></td></tr>
                    <tr><td colspan="4" style="padding-top: 6px;">Approved:</td></tr>
                </table>
                <table class="plain" style="margin-top: 14px;">
                    <tr>
                        <td class="c" style="width: 50%;"><span class="line">&nbsp;</span><br><span class="sm">{{ $card['sign']['head_title'] ?? 'Principal' }}</span></td>
                        <td class="c"><span class="line">&nbsp;</span><br><span class="sm">Teacher</span></td>
                    </tr>
                </table>
                <div class="bar" style="margin-top: 10px;">Cancellation of Eligibility to Transfer</div>
                <table class="plain" style="font-size: 8.5px;">
                    <tr><td style="width: 18%;">Admitted in:</td><td class="u"></td><td style="width: 4%;"></td><td class="c" rowspan="2" style="width: 42%; vertical-align: bottom;"><span class="line">&nbsp;</span><br><span class="sm">{{ $card['sign']['head_title'] ?? 'Principal' }}</span></td></tr>
                    <tr><td>Date:</td><td class="u"></td><td></td></tr>
                </table>
            </td>
        </tr>
    </table>
    <div class="page-break"></div>

    {{-- Inside: learning progress | observed values --}}
    <table>
        <tr>
            <td class="panel">
                <div class="bar">REPORT ON LEARNING PROGRESS AND ACHIEVEMENT</div>
                @if ($shs)
                    @foreach ($card['semesters'] as $semester)
                        @include('registrar::pdf.partials.deped-shs-semester', ['semester' => $semester, 'periods' => $card['periods']])
                    @endforeach
                @else
                    @include('registrar::pdf.partials.deped-grades', ['record' => $card])
                @endif

                <table class="grid" style="margin-top: 8px; width: 82%;">
                    <tr><th style="text-align: left;">Descriptors</th><th>Grading Scale</th><th>Remarks</th></tr>
                    @foreach ($card['descriptors'] as [$descriptor, $scale, $remark])
                        <tr><td>{{ $descriptor }}</td><td class="c">{{ $scale }}</td><td class="c">{{ $remark }}</td></tr>
                    @endforeach
                </table>
            </td>
            <td class="panel">
                <div class="bar">REPORT ON LEARNER'S OBSERVED VALUES</div>
                <table class="grid values">
                    <tr>
                        <th rowspan="2" style="width: 18%;">Core Values</th>
                        <th rowspan="2">Behavior Statements</th>
                        <th colspan="{{ $quarterCount }}">Quarter</th>
                    </tr>
                    <tr>@for ($q = 1; $q <= $quarterCount; $q++)<th style="width: 7%;">{{ $q }}</th>@endfor</tr>
                    @foreach ($card['coreValues'] as $value => $statements)
                        @foreach ($statements as $i => $statement)
                            <tr style="height: 30px;">
                                @if ($i === 0)<td class="b" rowspan="{{ count($statements) }}">{{ $value }}</td>@endif
                                <td>{{ $statement }}</td>
                                @for ($q = 1; $q <= $quarterCount; $q++)<td></td>@endfor
                            </tr>
                        @endforeach
                    @endforeach
                </table>
                <table class="grid" style="margin-top: 10px; width: 60%;">
                    <tr><th>Marking</th><th style="text-align: left;">Non-numerical Rating</th></tr>
                    @foreach ($card['marking'] as $mark => $meaning)
                        <tr><td class="c b">{{ $mark }}</td><td>{{ $meaning }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
    @if (! $loop->last)<div class="page-break"></div>@endif
@endforeach
@endsection
