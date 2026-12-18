@include('accounting::partials.styles')
@php
    $m = fn ($v) => '₱'.number_format((float) $v, 2);
    $ee = $lines->sum(fn ($l) => $l->employeeContributions());
    $er = $lines->sum(fn ($l) => $l->employerContributions());
@endphp
<div class="fees-stats">
    <div class="fees-stat"><div class="k">Employees</div><div class="v">{{ $lines->count() }}</div></div>
    <div class="fees-stat"><div class="k">Gross pay</div><div class="v">{{ $m($lines->sum('gross')) }}</div></div>
    <div class="fees-stat"><div class="k">Contributions (EE / ER)</div><div class="v">{{ $m($ee) }} / {{ $m($er) }}</div></div>
    <div class="fees-stat"><div class="k">Withholding tax</div><div class="v">{{ $m($lines->sum('withholding_tax')) }}</div></div>
    <div class="fees-stat"><div class="k">Other deductions</div><div class="v">{{ $m($lines->sum('other_deductions')) }}</div></div>
    <div class="fees-stat"><div class="k">Net pay</div><div class="v">{{ $m($lines->sum('net')) }}</div></div>
    <div class="fees-stat"><div class="k">Period</div><div class="v" style="font-size: .9rem;">{{ $run->period_from->format('M j') }} - {{ $run->period_to->format('M j, Y') }}</div></div>
    <div class="fees-stat"><div class="k">Pay date</div><div class="v" style="font-size: .9rem;">{{ $run->pay_date->format('M j, Y') }}</div></div>
</div>
@if ($run->isThirteenthMonth())
    <p class="fees-muted" style="font-size: .8rem; margin-top: .5rem;">13th month pay (PD 851): 1/12 of the basic salary earned in {{ $run->period_from->format('F') }} to {{ $run->period_to->format('F Y') }} ({{ \App\Modules\Payroll\Models\PayrollRun::THIRTEENTH_MONTH_HALVES[$run->cutoff]['label'] ?? '' }}), less late, undertime, absences and leave without pay. Cut-offs with no payroll yet are projected at the monthly rate (monthly-paid only); recompute after the remaining payroll is done, or adjust. No contributions; tax-exempt up to ₱{{ number_format((float) app(\App\Modules\Payroll\Services\ContributionService::class)->on($run->period_to)->general()['thirteenth_month_exempt'], 2) }} a year, shared by both halves (the 2nd half gets what the 1st half left). Consultants: from the consultant payroll, no exemption; {{ rtrim(rtrim(number_format((float) app(\App\Modules\Payroll\Services\ContributionService::class)->on($run->period_to)->general()['consultant_thirteenth_month_tax'] * 100, 2), '0'), '.') }}% of the whole amount is withheld.</p>
@elseif ($run->cutoff === 1 && app(\App\Modules\Payroll\Services\PayrollRateService::class)->get('general', $run->period_to)['contributions_on'] !== 'split')
    <p class="fees-muted" style="font-size: .8rem; margin-top: .5rem;">SSS, PhilHealth, Pag-IBIG and PERAA are deducted on the 2nd cut-off.</p>
@endif
