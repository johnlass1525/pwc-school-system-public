@extends('registrar::pdf.layout')

@section('title', $title)

@section('content')
    @include('registrar::pdf.partials.footer')
    @include('registrar::pdf.partials.header')

    <div class="doc-title">{{ $title }}</div>

    <table class="info">
        <tr>
            <td><span class="label">Name</span><br><span class="b">{{ $student->full_name }}</span></td>
            <td><span class="label">Student no.</span><br>{{ $student->student_no }}</td>
            <td><span class="label">LRN</span><br>{{ $student->lrn ?: '-' }}</td>
        </tr>
        <tr>
            <td><span class="label">Date of birth</span><br>{{ $student->birthdate?->format('F j, Y') ?? '-' }}</td>
            <td><span class="label">Sex</span><br>{{ $student->sex->getLabel() }}</td>
            <td><span class="label">Address</span><br>{{ $student->address ?: '-' }}</td>
        </tr>
        @if ($student->program)
            <tr>
                <td colspan="2"><span class="label">Course</span><br>{{ $student->program->name }} ({{ $student->program->code }})</td>
                <td><span class="label">Curriculum</span><br>{{ $student->curriculum?->label ?? '-' }}</td>
            </tr>
        @endif
    </table>

    @forelse ($terms as $t)
        @php $decimals = $t['usesPoints'] ? 2 : 0; @endphp
        <table class="grid" style="margin-top: 12px; page-break-inside: avoid;">
            <thead>
                <tr>
                    <th colspan="{{ $t['usesPoints'] ? 5 : 4 }}" style="text-align: left;">
                        {{ $t['term'] }} &middot; {{ $t['level'] }}@if ($t['program']) &middot; {{ $t['program'] }}@endif
                        @if ($t['status'] !== 'Enrolled' && $t['status'] !== 'Completed') <span class="muted">({{ $t['status'] }})</span>@endif
                    </th>
                </tr>
                <tr>
                    <th style="width: 80px; text-align: left;">Code</th>
                    <th style="text-align: left;">Descriptive Title</th>
                    @if ($t['usesPoints'])<th class="c" style="width: 45px;">Units</th>@endif
                    <th class="c" style="width: 60px;">Final Grade</th>
                    <th class="c" style="width: 75px;">Remarks</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($t['rows'] as $row)
                    <tr>
                        <td>{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        @if ($t['usesPoints'])<td class="c">{{ number_format($row['units'], 1) }}</td>@endif
                        <td class="c b">{{ $row['final'] === null ? '' : number_format((float) $row['final'], $decimals) }}</td>
                        <td class="c">{{ $row['remark'] }}</td>
                    </tr>
                @endforeach
                @if ($t['average'] !== null)
                    <tr>
                        <td colspan="{{ $t['usesPoints'] ? 3 : 2 }}" class="r b">{{ $t['usesPoints'] ? 'Term GWA' : 'General Average' }}</td>
                        <td class="c b">{{ number_format($t['average'], $decimals) }}</td>
                        <td></td>
                    </tr>
                @endif
            </tbody>
        </table>
    @empty
        <p class="muted">No academic records.</p>
    @endforelse

    @if ($isCollege)
        <table class="info" style="margin-top: 12px; width: 50%;">
            <tr><td class="b">Total units earned</td><td>{{ number_format($unitsEarned, 1) }}</td></tr>
            <tr><td class="b">General Weighted Average</td><td>{{ $gwa === null ? '-' : number_format($gwa, 2) }}</td></tr>
        </table>
        <p class="muted">Grading system: 1.00 highest &middot; 3.00 lowest passing &middot; 5.00 failed &middot; INC incomplete &middot; DRP dropped &middot; W withdrawn.</p>
    @endif

    @if ($torRemarks = $student->transcriptRemark?->remarks)
        <p style="margin-top: 12px;"><strong>Remarks:</strong><br>{!! nl2br(e($torRemarks)) !!}</p>
    @endif

    <p style="margin-top: 14px;">
        @if ($issuance->purpose) Issued for: <strong>{{ $issuance->purpose }}</strong>. @endif
        Nothing follows.
    </p>

    @php($sign = app(\App\Modules\Registrar\Services\SignatoryService::class)->forStudent($student))
    <table class="sign">
        <tr>
            <td>&nbsp;</td>
            <td><span class="line">{{ $sign['registrar_name'] ?: ' ' }}</span><br><span class="label">Registrar</span></td>
        </tr>
    </table>
@endsection
