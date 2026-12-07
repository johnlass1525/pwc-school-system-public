@extends('registrar::pdf.layout')

@section('title', 'Final grade sheet')

@section('content')
    @php
        $decimals = $usesPoints ? 2 : 0;
        $fmt = fn ($v) => $v === null ? '' : \App\Modules\Registrar\Services\GradingService::number((float) $v);
        $verified = collect($statuses)->every(fn ($s) => $s === \App\Modules\Registrar\Enums\GradeSheetStatus::Verified);
    @endphp
    @include('registrar::pdf.partials.footer')
    @include('registrar::pdf.partials.header')

    <div class="doc-title">Final Grade Sheet</div>

    <table class="info">
        <tr>
            <td><span class="label">Subject</span><br><span class="b">{{ $subject->code }}</span> - {{ $subject->name }}</td>
            <td><span class="label">Section</span><br>{{ $section->label }}</td>
            <td><span class="label">{{ $usesPoints ? 'Semester' : 'School year' }}</span><br>{{ $term->name }}</td>
            <td><span class="label">Instructor</span><br>{{ $instructor ?: '-' }}</td>
        </tr>
    </table>

    <table class="grid" style="margin-top: 10px;">
        <thead>
            <tr>
                <th class="c" style="width: 22px;">#</th>
                <th style="text-align: left; width: 80px;">Student no.</th>
                <th style="text-align: left;">Name</th>
                @foreach ($periods as $key => $label)
                    <th class="c" style="width: 52px;">{{ $label }}</th>
                @endforeach
                @if ($usesPoints)<th class="c" style="width: 46px;">Final %</th>@endif
                <th class="c" style="width: 52px;">Final Grade</th>
                <th class="c" style="width: 58px;">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="c">{{ $loop->iteration }}</td>
                    <td>{{ $row['student']->student_no }}</td>
                    <td>{{ $row['student']->full_name }}</td>
                    @foreach ($periods as $key => $label)
                        <td class="c">{{ $fmt($row['grades'][$key]) }}</td>
                    @endforeach
                    @if ($usesPoints)<td class="c">{{ $fmt($row['percentage']) }}</td>@endif
                    <td class="c b">{{ $row['final'] === null ? '' : number_format($row['final'], $decimals) }}</td>
                    <td class="c">{{ $row['remark'] }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ count($periods) + ($usesPoints ? 6 : 5) }}" class="c muted">No enrolled students take this subject in this section.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="muted" style="margin-top: 6px; font-size: 9px;">
        Grade sheets:
        @foreach ($periods as $key => $label)
            {{ $label }}: {{ $statuses[$key]?->getLabel() ?? 'Not encoded' }}@if (! $loop->last) &middot; @endif
        @endforeach
        @unless ($verified) &nbsp; (not all periods are verified yet) @endunless
    </p>

    <table class="sign">
        <tr>
            <td><span class="line">{{ $instructor ?: ' ' }}</span><br><span class="label">Instructor</span></td>
            <td><span class="line">{{ $sign['head_name'] ?: ' ' }}</span><br><span class="label">{{ $sign['head_title'] }}</span></td>
        </tr>
        <tr>
            <td>&nbsp;</td>
            <td><span class="line">{{ $sign['registrar_name'] ?: ' ' }}</span><br><span class="label">Registrar</span></td>
        </tr>
    </table>
@endsection
