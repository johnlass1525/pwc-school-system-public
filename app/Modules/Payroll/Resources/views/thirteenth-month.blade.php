@include('accounting::partials.styles')
<style>
    .thirteenth-table { font-size: .75rem; }
    .thirteenth-table th { font-size: .675rem; text-transform: none; letter-spacing: 0; padding: .25rem .35rem; white-space: nowrap; }
    .thirteenth-table td { padding: .2rem .35rem; white-space: nowrap; }
    .thirteenth-table td .muted { font-size: .65rem; }
    .thirteenth-table .r { text-align: right; }
    .thirteenth-table .c { text-align: center; }
</style>
<div class="fees-box">
    <p class="fees-muted">13th month pay {{ $report['year'] }} · {{ \App\Modules\Payroll\Services\ThirteenthMonthReportService::basis($report) }}</p>
    <div style="overflow-x: auto">@include('payroll::thirteenth-month-table', ['report' => $report])</div>
</div>
