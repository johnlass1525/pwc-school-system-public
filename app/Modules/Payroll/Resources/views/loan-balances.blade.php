@include('accounting::partials.styles')
<div class="fees-box">
    <p class="fees-muted">Loans entered in Pay Items · deducted and balance from posted payroll</p>
    @include('payroll::loan-balances-table', ['report' => $report, 'history' => $history])
</div>
