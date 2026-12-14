@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Total discounts and scholarships</div><div class="v" style="color: var(--primary-700)">{{ $peso($total) }}</div></div>
        <div class="fees-stat"><div class="k">Students</div><div class="v">{{ number_format($students) }}</div></div>
        @foreach ($groups->take(4) as $g)
            <div class="fees-stat"><div class="k">{{ $g['label'] }}</div><div class="v">{{ $peso($g['amount']) }} · {{ $g['count'] }}</div></div>
        @endforeach
    </div>

    @if ($groups->isEmpty())
        <p class="fees-muted">No discounts or scholarships this semester.</p>
    @else
        <table class="fees-table">
            <thead><tr><th>Discount / scholarship</th><th>Kind</th><th class="r">Students</th><th class="r">Amount</th></tr></thead>
            <tbody>
                @foreach ($groups as $g)
                    <tr><td>{{ $g['label'] }}</td><td>{{ $g['type'] }}</td><td class="r">{{ $g['count'] }}</td><td class="r">{{ $peso($g['amount']) }}</td></tr>
                @endforeach
                <tr class="total"><td colspan="3">Total</td><td class="r">{{ $peso($total) }}</td></tr>
            </tbody>
        </table>

        @foreach ($groups as $g)
            <div class="fees-card">
                <h4>{{ $g['label'] }} ({{ $g['count'] }})</h4>
                <table class="fees-table">
                    <thead><tr><th>Student</th><th>Course / level</th><th>Basis</th><th>Date</th><th class="r">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($g['rows'] as $r)
                            <tr>
                                <td>{{ $r['enrollment']->student->student_no }} · {{ $r['enrollment']->student->full_name }}</td>
                                <td>{{ $r['enrollment']->program?->code ?? '' }} {{ $r['enrollment']->gradeLevel?->name }}</td>
                                <td>{{ $r['detail'] }}</td>
                                <td>{{ $r['date']?->format('M j, Y') }}</td>
                                <td class="r">{{ $peso($r['amount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif
</div>
