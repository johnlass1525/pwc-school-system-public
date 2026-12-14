@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <p class="fees-muted">{{ $heading }} · as of {{ today()->format('F j, Y') }}</p>
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Accounts</div><div class="v">{{ number_format($totals['accounts']) }}</div></div>
        <div class="fees-stat"><div class="k">Total balance</div><div class="v" style="color: var(--primary-700)">{{ $peso($totals['balance']) }}</div></div>
        @foreach ($buckets as $key => $label)
            <div class="fees-stat"><div class="k">{{ $label }}</div><div class="v" @if ($key !== 'not_due' && $totals['aging'][$key] > 0) style="color: var(--danger-700, #b91c1c)" @endif>{{ $peso($totals['aging'][$key]) }}</div></div>
        @endforeach
    </div>

    @if ($accounts->isEmpty())
        <p class="fees-muted">No students with a balance for these filters.</p>
    @else
        <div style="overflow-x: auto;">
            <table class="fees-table">
                <thead><tr>
                    <th>Student</th><th>Course / level · section</th>@if ($allTerms)<th>Semester</th>@endif
                    <th class="r">Balance</th>@foreach ($buckets as $label)<th class="r">{{ $label }}</th>@endforeach<th>Oldest due</th>
                </tr></thead>
                <tbody>
                    @foreach ($accounts as $a)
                        @php $e = $a['enrollment']; @endphp
                        <tr>
                            <td>
                                <a href="{{ \App\Modules\Accounting\Filament\Pages\StudentLedger::getUrl(['student' => $e->student_id]) }}" style="color: var(--primary-600);">{{ $e->student->student_no }}</a>
                                · {{ $e->student->full_name }}
                            </td>
                            <td>{{ $e->program?->code ?? $e->gradeLevel?->name }}{{ $e->program ? ' '.$e->gradeLevel?->name : '' }}{{ $e->section ? ' · '.$e->section->name : '' }}</td>
                            @if ($allTerms)<td>{{ $e->term->schoolYear->name }} {{ $e->term->type->getLabel() }}</td>@endif
                            <td class="r"><b>{{ $peso($a['balance']) }}</b></td>
                            @foreach ($buckets as $key => $label)
                                <td class="r">{{ $a['aging'][$key] > 0 ? $peso($a['aging'][$key]) : '' }}</td>
                            @endforeach
                            <td>{{ $a['oldest_due']?->format('M j, Y') }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td colspan="{{ $allTerms ? 3 : 2 }}">Total ({{ number_format($totals['accounts']) }})</td>
                        <td class="r">{{ $peso($totals['balance']) }}</td>
                        @foreach ($buckets as $key => $label)<td class="r">{{ $peso($totals['aging'][$key]) }}</td>@endforeach
                        <td></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="fees-muted">Payments and discounts cover the installments in order (downpayment first). An installment without a due date (full payment, added charges) counts from the assessment date.</p>
    @endif
</div>
