@php
    $m = fn ($v) => number_format((float) $v, 2);
    $d = $line->details ?? [];
    $e = $line->employee;
@endphp
<div class="doc-title">Payslip</div>
<p class="c">{{ $run->label }} · Pay date {{ $run->pay_date->format('F j, Y') }}</p>
<table class="info" style="width: 100%;">
    <tr><td style="width: 50%;"><span class="label">Employee</span><br><b>{{ $e->full_name }}</b> ({{ $e->employee_no }})</td>
        <td><span class="label">Position / office</span><br>{{ $e->position?->name ?? '-' }}{{ $e->department ? ' · '.$e->department->name : '' }}</td></tr>
    @if ($run->isThirteenthMonth())
    @php $t = $d['thirteenth_month'] ?? []; @endphp
    <tr><td><span class="label">Basic salary earned in {{ $run->period_year }}</span><br>₱{{ $m($t['basic_earned'] ?? 0) }} ÷ 12</td>
        <td><span class="label">From</span><br>Payroll ₱{{ $m($t['from_payroll'] ?? 0) }} ({{ $t['payroll_cutoffs'] ?? 0 }} cut-offs){{ ($t['projected'] ?? 0) > 0 ? ' · projected ₱'.$m($t['projected']).' ('.($t['projected_cutoffs'] ?? 0).' cut-offs)' : '' }}</td></tr>
    @else
    <tr><td><span class="label">Rate</span><br>{{ ucfirst($line->pay_basis) }} ₱{{ $m($line->rate) }} (daily ₱{{ $m($d['daily_rate'] ?? 0) }})</td>
        <td><span class="label">Attendance</span><br>Late {{ $d['dtr']['late'] ?? 0 }} min · Undertime {{ $d['dtr']['undertime'] ?? 0 }} min · Days worked {{ $d['dtr']['days_worked'] ?? 0 }}{{ ($d['unpaid_leave_days'] ?? 0) > 0 ? ' · LWOP '.$d['unpaid_leave_days'].' day(s)' : '' }}</td></tr>
    @endif
</table>
<table style="width: 100%; margin-top: 8px;">
    <tr>
        <td style="width: 50%; vertical-align: top; padding-right: 6px;">
            <table class="grid">
                <thead><tr><th>Earnings</th><th class="r">Amount</th></tr></thead>
                <tbody>
                    <tr><td>{{ $run->isThirteenthMonth() ? '13th month pay' : 'Basic pay' }}</td><td class="r">{{ $m($line->basic) }}</td></tr>
                    @foreach ($d['absences'] ?? [] as $a)
                        <tr><td>Less: {{ $a['name'] }}</td><td class="r">({{ $m($a['amount']) }})</td></tr>
                    @endforeach
                    @foreach ($d['earnings'] ?? [] as $a)
                        <tr><td>{{ $a['name'] }}{{ empty($a['taxable']) ? ' (non-taxable)' : '' }}</td><td class="r">{{ $m($a['amount']) }}</td></tr>
                    @endforeach
                    <tr class="b"><td>GROSS PAY</td><td class="r">{{ $m($line->gross) }}</td></tr>
                </tbody>
            </table>
        </td>
        <td style="width: 50%; vertical-align: top; padding-left: 6px;">
            <table class="grid">
                <thead><tr><th>Deductions</th><th class="r">Amount</th></tr></thead>
                <tbody>
                    @unless ($run->isThirteenthMonth())
                    <tr><td>SSS</td><td class="r">{{ $m($line->sss_ee) }}</td></tr>
                    <tr><td>PhilHealth</td><td class="r">{{ $m($line->philhealth_ee) }}</td></tr>
                    <tr><td>Pag-IBIG</td><td class="r">{{ $m($line->pagibig_ee) }}</td></tr>
                    @endunless
                    @if ((float) $line->peraa_ee > 0)
                        <tr><td>PERAA</td><td class="r">{{ $m($line->peraa_ee) }}</td></tr>
                    @endif
                    <tr><td>Withholding tax</td><td class="r">{{ $m($line->withholding_tax) }}</td></tr>
                    @foreach ($d['deductions'] ?? [] as $a)
                        <tr><td>{{ $a['name'] }}</td><td class="r">{{ $m($a['amount']) }}</td></tr>
                    @endforeach
                    <tr class="b"><td>TOTAL DEDUCTIONS</td><td class="r">{{ $m($line->totalDeductions()) }}</td></tr>
                </tbody>
            </table>
        </td>
    </tr>
</table>
<table class="grid" style="margin-top: 8px;"><tr class="b"><td>NET PAY</td><td class="r" style="font-size: 13px;">₱{{ $m($line->net) }}</td></tr></table>
@unless ($run->isThirteenthMonth())
<p class="muted">Employer share: SSS {{ $m($line->sss_er) }} + EC {{ $m($line->sss_ec) }}, PhilHealth {{ $m($line->philhealth_er) }}, Pag-IBIG {{ $m($line->pagibig_er) }}{{ (float) $line->peraa_er > 0 ? ', PERAA '.$m($line->peraa_er) : '' }}.{{ $run->isPosted() ? '' : ' DRAFT: not yet posted.' }}</p>
@else
<p class="muted">No SSS, PhilHealth or Pag-IBIG on 13th month pay.{{ $run->isPosted() ? '' : ' DRAFT: not yet posted.' }}</p>
@endunless
<table style="width: 100%; margin-top: 24px;"><tr><td style="width: 45%;">Received by:<br><br><br>______________________________<br><span class="muted">{{ $e->full_name }}</span></td><td></td></tr></table>
