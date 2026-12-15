@include('accounting::partials.styles')
<div class="fees-box">
    <p class="fees-muted">Loans entered in Pay Items · paid and balance from posted payroll and payments outside payroll</p>
    @include('payroll::loan-balances-table', ['report' => $report, 'history' => $history])
</div>
