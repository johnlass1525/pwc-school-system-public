@include('accounting::partials.styles')
<div class="fees-box">
    <p class="fees-muted">{{ $report['title'] }} · {{ $report['period'] }} · from posted payroll (both cut-offs of the month)</p>
    @include('payroll::remittance-table', ['report' => $report])
</div>
