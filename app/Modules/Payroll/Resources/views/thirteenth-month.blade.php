@include('accounting::partials.styles')
<div class="fees-box">
    <p class="fees-muted">13th month pay {{ $report['year'] }} · {{ \App\Modules\Payroll\Services\ThirteenthMonthReportService::basis($report) }}</p>
    <div style="overflow-x: auto">@include('payroll::thirteenth-month-table', ['report' => $report])</div>
</div>
