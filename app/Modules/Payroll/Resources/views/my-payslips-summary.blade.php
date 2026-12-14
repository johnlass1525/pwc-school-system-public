@include('accounting::partials.styles')
@if ($employee)
    @php $m = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
    <p class="fees-muted">{{ $employee->full_name }} ({{ $employee->employee_no }}) · {{ $year }} so far, {{ $count }} {{ Str::plural('payslip', $count) }}</p>
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Gross pay</div><div class="v">{{ $m($totals['gross']) }}</div></div>
        <div class="fees-stat"><div class="k">Contributions</div><div class="v">{{ $m($totals['contributions']) }}</div></div>
        <div class="fees-stat"><div class="k">Tax withheld</div><div class="v">{{ $m($totals['tax']) }}</div></div>
        <div class="fees-stat"><div class="k">Net pay</div><div class="v">{{ $m($totals['net']) }}</div></div>
    </div>
@endif
