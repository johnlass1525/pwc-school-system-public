@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); $colors = ['Overdue' => '#b91c1c', 'Due this week' => '#b45309', 'Not yet due' => '#4b5563', 'Kept' => '#15803d']; @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <div class="fees-stats">
        @foreach ($counts as $status => $count)
            <div class="fees-stat"><div class="k">{{ $status }}</div><div class="v" style="color: {{ $colors[$status] }}">{{ $count }}</div></div>
        @endforeach
    </div>

    @if ($notes->isEmpty())
        <p class="fees-muted">No active promissory notes for these filters.</p>
    @else
        <div style="overflow-x: auto;">
            <table class="fees-table">
                <thead><tr><th>PN no.</th><th>Student</th><th>Semester</th><th class="r">Promised</th><th>Pay by</th><th class="r">Paid since note</th><th class="r">Semester balance</th><th>Status</th><th>Approved by</th></tr></thead>
                <tbody>
                    @foreach ($notes as $n)
                        <tr>
                            <td>{{ $n['note']->pn_no }}</td>
                            <td>{{ $n['note']->student?->student_no }} · {{ $n['note']->student?->full_name }}</td>
                            <td>{{ $n['note']->term?->schoolYear?->name }} {{ $n['note']->term?->type->getLabel() }}</td>
                            <td class="r">{{ $peso($n['note']->amount) }}</td>
                            <td>{{ $n['note']->promised_on->format('M j, Y') }}</td>
                            <td class="r">{{ $peso($n['paid_since']) }}</td>
                            <td class="r">{{ $peso($n['balance']) }}</td>
                            <td style="color: {{ $colors[$n['status']] }}; font-weight: 600;">
                                {{ $n['status'] }}
                                @if ($n['status'] === 'Overdue') ({{ abs($n['days_left']) }} {{ str('day')->plural(abs($n['days_left'])) }}) @endif
                            </td>
                            <td>{{ $n['note']->approved_by }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="fees-muted">Kept: the student has paid the promised amount since the note, or the semester is fully paid. Mark it settled in Promissory notes.</p>
    @endif
</div>
