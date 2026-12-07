@extends('registrar::pdf.layout')

@section('title', 'Report card')

@section('content')
@foreach ($cards as $card)
    @php
        $e = $card['enrollment'];
        $s = $card['student'];
        $decimals = $card['usesPoints'] ? 2 : 0;
        $fmt = fn ($v) => $v === null ? '' : number_format((float) $v, $decimals);
        $periodFmt = fn ($v) => $v === null ? '' : (($card['periodPercentages'] ?? false) ? \App\Modules\Registrar\Services\GradingService::number((float) $v) : $fmt($v));
        $sign = app(\App\Modules\Registrar\Services\SignatoryService::class)->forEnrollment($e);
    @endphp

    @include('registrar::pdf.partials.header')

    <div class="doc-title">
        {{ $card['usesPoints'] ? 'Grade Slip' : 'Report on Learning Progress and Achievement' }}
    </div>

    <table class="info">
        <tr>
            <td><span class="label">Name</span><br><span class="b">{{ $s->full_name }}</span></td>
            <td><span class="label">Student no.</span><br>{{ $s->student_no }}</td>
            <td><span class="label">LRN</span><br>{{ $s->lrn ?: '-' }}</td>
            <td><span class="label">Sex</span><br>{{ $s->sex->getLabel() }}</td>
        </tr>
        <tr>
            <td><span class="label">{{ $card['usesPoints'] ? 'Year level' : 'Grade level' }}</span><br>{{ $e->gradeLevel->name }}</td>
            <td><span class="label">{{ $e->program ? ($card['usesPoints'] ? 'Program' : 'Strand') : 'Section' }}</span><br>{{ $e->program?->code ?? ($e->section?->name ?? '-') }}</td>
            <td><span class="label">{{ $e->program ? 'Section' : 'Adviser' }}</span><br>{{ $e->program ? ($e->section?->name ?? '-') : ($e->section?->adviser_name ?: '-') }}</td>
            <td><span class="label">Term</span><br>{{ $e->term->name }}</td>
        </tr>
    </table>

    <table class="grid" style="margin-top: 12px;">
        <thead>
            <tr>
                <th style="text-align: left;">{{ $card['usesPoints'] ? 'Subject' : 'Learning Areas' }}</th>
                @if ($card['showTerm'])<th class="c" style="width: 55px;">Term</th>@endif
                @if ($card['usesPoints'])<th class="c" style="width: 40px;">Units</th>@endif
                @foreach ($card['periods'] as $label)
                    <th class="c" style="width: 58px;">{{ $label }}</th>
                @endforeach
                <th class="c" style="width: 62px;">Final Grade</th>
                <th class="c" style="width: 62px;">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($card['rows'] as $row)
                <tr>
                    <td>{{ $row['name'] }} <span class="muted">({{ $row['code'] }})</span></td>
                    @if ($card['showTerm'])<td class="c">{{ $row['term'] ?? '' }}</td>@endif
                    @if ($card['usesPoints'])<td class="c">{{ number_format($row['units'], 1) }}</td>@endif
                    @foreach ($card['periods'] as $period => $label)
                        <td class="c">{{ $periodFmt($row['grades'][$period]) }}</td>
                    @endforeach
                    <td class="c b">{{ $fmt($row['final']) }}</td>
                    <td class="c">{{ $row['remark'] }}</td>
                </tr>
            @endforeach
            <tr>
                <td class="r b" colspan="{{ count($card['periods']) + ($card['usesPoints'] ? 2 : 1) + ($card['showTerm'] ? 1 : 0) }}">{{ $card['averageLabel'] }}</td>
                <td class="c b">{{ $card['average'] === null ? '' : number_format($card['average'], $decimals) }}</td>
                <td class="c">{{ $card['descriptor'] }}</td>
            </tr>
            @if ($card['honor'] ?? null)
                <tr>
                    <td class="r b" colspan="{{ count($card['periods']) + ($card['usesPoints'] ? 2 : 1) + ($card['showTerm'] ? 1 : 0) }}">Academic Honor</td>
                    <td class="c b" colspan="2">{{ $card['honor'] }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    @if ($card['descriptors'])
        <table class="grid" style="margin-top: 12px; width: 60%;">
            <tr><th style="text-align: left;">Descriptor</th><th>Grading Scale</th><th>Remarks</th></tr>
            @php $mins = array_keys($card['descriptors']); @endphp
            @foreach ($card['descriptors'] as $min => $label)
                @php $next = $loop->first ? 100 : $mins[$loop->index - 1] - 1; @endphp
                <tr>
                    <td>{{ $label }}</td>
                    <td class="c">{{ $min == 0 ? 'Below '.$mins[$loop->index - 1] : "{$min}-{$next}" }}</td>
                    <td class="c">{{ $min >= config("grading.departments.{$card['department']->value}.passing") ? 'Passed' : 'Failed' }}</td>
                </tr>
            @endforeach
        </table>
    @else
        <p class="muted" style="margin-top: 10px;">
            Grading system: 1.00 highest &middot; 3.00 lowest passing &middot; 5.00 failed &middot; INC incomplete &middot; DRP dropped.
        </p>
    @endif

    <table class="sign">
        <tr>
            <td><span class="line">{{ $card['usesPoints'] ? ($sign['registrar_name'] ?: ' ') : ($e->section?->adviser_name ?: ' ') }}</span><br>
                <span class="label">{{ $card['usesPoints'] ? 'Registrar' : 'Class Adviser' }}</span></td>
            <td><span class="line">{{ $sign['head_name'] ?: ' ' }}</span><br>
                <span class="label">{{ $sign['head_title'] }}</span></td>
        </tr>
    </table>

    <p class="muted" style="margin-top: 18px;">Printed {{ now()->format('F j, Y g:i A') }}</p>

    @unless ($loop->last)
        <div class="page-break"></div>
    @endunless
@endforeach
@endsection
