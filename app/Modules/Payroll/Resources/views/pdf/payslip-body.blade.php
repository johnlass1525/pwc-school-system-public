{{-- One payslip (school layout): only the earnings and deductions with an amount, a cut line, and the stub to sign.
     $items comes from PayslipLayout::items(). --}}
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $e = $line->employee;
    $name = trim($e->last_name.', '.$e->first_name.($e->middle_name ? ' '.mb_substr($e->middle_name, 0, 1).'.' : '').($e->suffix ? ' '.$e->suffix : ''));
    $schoolName = $school['name'] ?? config('school.name');
    $period = 'Payroll Period: '.$run->period_from->format('m/d/Y').' - '.$run->period_to->format('m/d/Y').($run->isThirteenthMonth() ? ' (13th Month Pay)' : '');
@endphp
<div class="school">{{ $schoolName }}</div>
<div>{{ $period }}{{ $run->isPosted() ? '' : ' - DRAFT' }}</div>
<div class="name"><b>NAME:</b> {{ $name }} ({{ $e->employee_no }})</div>

<table class="items">
    <tr><td class="head" colspan="2">EARNINGS:</td></tr>
    @foreach ($items['earnings'] as [$label, $amount])
        <tr><td class="item">{{ $label }}</td><td class="amount">{{ $m($amount) }}</td></tr>
    @endforeach
    <tr class="b"><td class="item">GROSS PAY:</td><td class="amount">{{ $m($line->gross) }}</td></tr>
    <tr class="gap"><td colspan="2"></td></tr>
    <tr><td class="head" colspan="2">DEDUCTIONS:</td></tr>
    @foreach ($items['deductions'] as [$label, $amount])
        <tr><td class="item">{{ $label }}</td><td class="amount">{{ $m($amount) }}</td></tr>
    @endforeach
    <tr class="b"><td class="item">TOTAL DEDUCTIONS:</td><td class="amount">{{ $m($line->totalDeductions()) }}</td></tr>
    <tr class="b"><td class="item">NET PAY:</td><td class="amount">{{ $m($line->net) }}</td></tr>
</table>

<div class="cut"></div>

<div class="school">{{ $schoolName }}</div>
<div>{{ $period }}</div>
<table class="items stub" style="margin-top: 5px;">
    <tr class="b"><td class="item">GROSS PAY:</td><td class="amount">{{ $m($line->gross) }}</td></tr>
    <tr class="b"><td class="item">TOTAL DEDUCTIONS:</td><td class="amount">{{ $m($line->totalDeductions()) }}</td></tr>
    <tr class="b"><td class="item">NET PAY:</td><td class="amount">{{ $m($line->net) }}</td></tr>
    <tr class="gap"><td colspan="2"></td></tr>
    <tr><td>Received by / Date</td><td class="amount"></td></tr>
    <tr><td class="sign">__________________________</td><td class="amount"></td></tr>
    <tr><td>Signature over printed name</td><td class="amount"></td></tr>
</table>
