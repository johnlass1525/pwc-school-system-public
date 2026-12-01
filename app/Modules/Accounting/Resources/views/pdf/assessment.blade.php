@extends('registrar::pdf.layout')

@section('title', 'Certification of registration')

@section('content')
    @php
        $m = fn ($v) => number_format((float) $v, 2);
        $u = fn ($v) => number_format((float) $v, 1);
        $student = $enrollment->student;
        $lines = $assessment->lines;
        $cat = \App\Modules\Accounting\Enums\FeeCategory::class;
        $department = mb_strtoupper($enrollment->gradeLevel?->department?->getLabel() ?? '')
            .($enrollment->curriculum?->class_schedule === \App\Modules\Registrar\Enums\ClassSchedule::Evening ? ' EVENING' : '');
        $course = $enrollment->program
            ? mb_strtoupper($enrollment->program->name)
                .($enrollment->curriculum?->major ? ' MAJOR IN '.mb_strtoupper($enrollment->curriculum->major) : '')
                .($enrollment->curriculum?->class_schedule === \App\Modules\Registrar\Enums\ClassSchedule::Evening ? ' (EVENING PROGRAM)' : '')
            : '-';
        $year = preg_replace('/\D/', '', (string) $enrollment->gradeLevel?->code) ?: $enrollment->gradeLevel?->name;
        $groups = [
            'TUITION FEE' => [$cat::Tuition],
            'MISCELLANEOUS FEES' => [$cat::Miscellaneous],
            'OTHER CHARGES' => [$cat::OtherCharge, $cat::OtherSchoolFee, $cat::SchoolFacilities],
        ];
    @endphp
    <style>
        @page { margin: 18px 30px 22px; }
        body { font-size: 9.5px; }
        .header img { height: 46px; }
        .cor td, .cor th { padding: 1px 4px; font-size: 9.5px; }
        .cor th { border-top: 1px solid #333; border-bottom: 1px solid #333; font-size: 9px; text-align: left; }
        .fees td { padding: 0 4px; font-size: 8.5px; line-height: 1.1; }
        .indent { padding-left: 14px !important; }
        .tot td { font-weight: bold; }
    </style>

    <div class="header" style="border-bottom: 0; margin-bottom: 4px;">
        @if ($school['logo'])
            <img src="{{ $school['logo'] }}" alt="">
        @endif
        <div class="school">{{ mb_strtoupper($school['name']) }}</div>
        @if ($school['address'])<div class="sub">{{ $school['address'] }}</div>@endif
        <div class="b" style="margin-top: 3px;">{{ $department }}</div>
        <div class="b" style="font-size: 12px;">CERTIFICATION OF REGISTRATION</div>
        <div>{{ $enrollment->term->type->getLabel() }} SY {{ str_replace('-', ' - ', $enrollment->term->schoolYear->name) }}</div>
        <div style="clear: both;"></div>
    </div>
    <div class="r muted" style="font-size: 8.5px;">Date and time printed: {{ now()->format('Y-m-d H:i:s') }}</div>

    <table class="info" style="margin: 4px 0 8px;">
        <tr><td style="width: 14%;">Student ID</td><td class="b" style="width: 36%;">{{ $student->student_no }}</td><td style="width: 14%;">Course/Major</td><td class="b">{{ $course }}</td></tr>
        <tr><td>Student Name</td><td class="b">{{ mb_strtoupper($student->full_name) }}</td><td>Year Level</td><td><b>{{ $year }}</b> <span style="padding-left: 24px;">Gender : </span>{{ $student->sex ? ucfirst((string) ($student->sex->value ?? $student->sex)) : '-' }}</td></tr>
        <tr><td>Student Type</td><td>{{ $studentType }}</td><td>Section</td><td>{{ $enrollment->section?->name ?? '-' }}</td></tr>
    </table>

    <table class="cor">
        <thead>
            <tr><th>SUBJECT CODE</th><th>SUBJECT TITLE</th><th>SCHEDULE</th><th>SECTION/ROOM #</th><th class="c">LEC/LAB<br>UNITS</th><th class="c">UNITS<br>TAKEN</th></tr>
        </thead>
        <tbody>
            @foreach ($subjects as $s)
                @php $subject = $s['line']->subject; @endphp
                <tr>
                    <td>{{ $subject->code }}</td>
                    <td>{{ $subject->name }}</td>
                    <td>{{ $s['schedule'] }}</td>
                    <td>{{ $s['section'] }}</td>
                    <td class="c">{{ $u($subject->lec_units ?? $subject->units) }}/{{ $u($subject->lab_units ?? 0) }}</td>
                    <td class="c">{{ $u($subject->units) }}</td>
                </tr>
            @endforeach
            <tr><td colspan="6" class="c b" style="border-top: 1px solid #333;">TOTAL LOAD UNITS : {{ $u($subjects->sum(fn ($s) => (float) $s['line']->subject->units)) }}</td></tr>
        </tbody>
    </table>

    @php
        // Left: fee details; right: payment details. One row per line so the table can flow across pages.
        $left = [];
        foreach ($groups as $title => $categories) {
            $rows = $lines->filter(fn ($l) => in_array($l->category, $categories, true))->sortBy(fn ($l) => array_search($l->category, $categories, true));
            if ($rows->isEmpty()) {
                continue;
            }
            if ($title === 'TUITION FEE') {
                $left[] = ['TUITION FEE', $m($rows->sum('amount')), 'b'];
                continue;
            }
            $left[] = [$title, '', 'b'];
            foreach ($rows as $line) {
                $left[] = [$line->description, $m($line->amount), 'indent'];
            }
            $left[] = ['TOTAL '.($title === 'MISCELLANEOUS FEES' ? 'MISCELLANEOUS' : 'OTHER CHARGE'), $m($rows->sum('amount')), 'b'];
        }
        $left[] = ['', '', ''];
        $left[] = ['TOTAL ASSESSMENT', 'Php '.$m($assessment->gross), 'b'];
        if ($charges > 0) {
            $left[] = ['ADDED CHARGES', 'Php '.$m($charges), 'b'];
        }
        $left[] = ['DISCOUNTS AVAILED', 'Php '.$m($discounts), 'b'];
        $left[] = ['TOTAL BALANCE DUE', 'Php '.$m($account['balance']), 'b'];

        $right = [
            ['PAYMENT MODE', $assessment->scheme?->name ?? 'Full payment', ''],
            ['AMOUNT PAID', $m($account['paid']), ''],
        ];
        if ($firstPayment) {
            $right[] = ['DATE PAID', $firstPayment->payment->paid_on->format('n/j/Y'), ''];
            $right[] = ['PAYMENT TYPE', $firstPayment->payment->method->getLabel(), ''];
            $right[] = ['REFERENCE NUMBER', $firstPayment->payment->or_no, ''];
        }
        if ($schedule !== []) {
            $right[] = ['', '', ''];
            foreach ($schedule as $i) {
                $right[] = [mb_strtoupper($i['label']).':', $m($i['amount']).($i['due_on'] ? '  ('.\Illuminate\Support\Carbon::parse($i['due_on'])->format('M j, Y').')' : ''), 'b'];
            }
            $right[] = ['', '', ''];
            $right[] = ['note', '(NOTE: Above installment schedule may change based on actual payment and after enrolment adjustments.)', 'muted'];
        }
        $count = max(count($left), count($right));
    @endphp

    <table class="fees" style="margin-top: 8px;">
        <tr>
            <td colspan="2" class="c b" style="width: 56%;">:: FEE DETAILS ::</td>
            <td style="width: 3%;"></td>
            <td colspan="2" class="c b">:: PAYMENT DETAILS ::</td>
        </tr>
        @for ($n = 0; $n < $count; $n++)
            @php [$l1, $l2, $lc] = $left[$n] ?? ['', '', '']; [$r1, $r2, $rc] = $right[$n] ?? ['', '', '']; @endphp
            <tr>
                <td class="{{ $lc === 'indent' ? 'indent' : $lc }}" style="width: 44%;">{{ $l1 }}</td>
                <td class="r {{ $lc === 'b' ? 'b' : '' }}" style="width: 12%;">{{ $l2 }}</td>
                <td></td>
                @if ($r1 === 'note')
                    <td colspan="2" class="muted">{{ $r2 }}</td>
                @else
                    <td class="{{ $rc }}" style="width: 18%;">{{ $r1 }}</td>
                    <td class="{{ $rc }}">{{ $r2 }}</td>
                @endif
            </tr>
        @endfor
    </table>

    <table style="margin-top: 14px;">
        <tr>
            <td style="width: 50%;">Advised by : <b>{{ $assessment->assessor?->name }}</b></td>
            <td style="width: 50%;">Printed by : <b>{{ auth()->user()?->name }}</b></td>
        </tr>
    </table>

    <div class="page-break"></div>

    @include('accounting::pdf.partials.registration-confirmation')
@endsection
