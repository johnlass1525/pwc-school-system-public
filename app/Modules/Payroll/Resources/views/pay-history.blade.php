@include('accounting::partials.styles')
<div class="fees-box" style="overflow-x: auto;">
    <p class="fees-muted">{{ $report['period'] }} · posted payroll and drafts (marked draft) · absences are negative earnings · loan payments outside payroll are listed but not in gross, deductions or net</p>
    @include('payroll::pay-history-tables', ['view' => $view, 'report' => $report])
</div>
