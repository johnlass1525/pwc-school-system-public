@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    @if ($accounts->isEmpty())
        <p class="fees-muted">No accounts for these filters.</p>
    @else
        <p class="fees-muted">{{ number_format($accounts->count()) }} statement(s). Print one, or all with the button above (one page each).</p>
        <div style="overflow-x: auto;">
            <table class="fees-table">
                <thead><tr><th>Student</th><th>Semester</th><th>Course / level · section</th><th class="r">Balance</th><th class="r">Due now</th><th>Next due</th><th></th></tr></thead>
                <tbody>
                    @foreach ($accounts as $a)
                        @php $e = $a['enrollment']; @endphp
                        <tr>
                            <td>{{ $e->student->student_no }} · {{ $e->student->full_name }}</td>
                            <td>{{ $e->term->schoolYear->name }} {{ $e->term->type->getLabel() }}</td>
                            <td>{{ $e->program?->code ?? $e->gradeLevel?->name }}{{ $e->program ? ' '.$e->gradeLevel?->name : '' }}{{ $e->section ? ' · '.$e->section->name : '' }}</td>
                            <td class="r"><b>{{ $peso($a['balance']) }}</b></td>
                            <td class="r">{{ $peso($a['due_now']) }}</td>
                            <td>{{ $a['next_due']?->format('M j, Y') }}</td>
                            <td><a href="{{ route('receivables-documents.statement', $e) }}" target="_blank" style="color: var(--primary-600);">Print</a></td>
                        </tr>
                    @endforeach
                    <tr class="total"><td colspan="3">Total</td><td class="r">{{ $peso($accounts->where('balance', '>', 0)->sum('balance')) }}</td><td class="r">{{ $peso($accounts->sum('due_now')) }}</td><td colspan="2"></td></tr>
                </tbody>
            </table>
        </div>
    @endif
</div>
