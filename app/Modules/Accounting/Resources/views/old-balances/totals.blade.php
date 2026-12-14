@include('accounting::partials.styles')
<div class="fees-stats">
    <div class="fees-stat"><div class="k">Old balances</div><div class="v">{{ number_format($totals['count']) }}</div></div>
    <div class="fees-stat"><div class="k">Carried over</div><div class="v">₱{{ number_format($totals['amount'], 2) }}</div></div>
    <div class="fees-stat"><div class="k">Paid since</div><div class="v">₱{{ number_format($totals['paid'], 2) }}</div></div>
    <div class="fees-stat"><div class="k">Still owed</div><div class="v">₱{{ number_format($totals['remaining'], 2) }}</div></div>
</div>
