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
@if ($run->cutoff === 1 && app(\App\Modules\Payroll\Services\PayrollRateService::class)->get('general', $run->period_to)['contributions_on'] !== 'split')
    <p class="fees-muted" style="font-size: .8rem; margin-top: .5rem;">SSS, PhilHealth, Pag-IBIG and PERAA are deducted on the 2nd cut-off.</p>
@endif
