@extends('registrar::pdf.layout')

@section('title', 'Promissory note monitoring')

@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp
    @include('registrar::pdf.partials.header')

    <div class="doc-title">Promissory note monitoring</div>
    <p class="c">{{ $heading }} · as of {{ today()->format('F j, Y') }}</p>

    <table class="grid">
        <thead><tr><th>PN no.</th><th>Student</th><th>Semester</th><th class="r">Promised</th><th>Pay by</th><th class="r">Paid since</th><th class="r">Balance</th><th>Status</th></tr></thead>
        <tbody>
            @forelse ($notes as $n)
                <tr>
                    <td>{{ $n['note']->pn_no }}</td>
                    <td>{{ $n['note']->student?->student_no }} {{ mb_strtoupper($n['note']->student?->full_name ?? '') }}</td>
                    <td>{{ $n['note']->term?->schoolYear?->name }} {{ $n['note']->term?->type->getLabel() }}</td>
                    <td class="r">{{ $m($n['note']->amount) }}</td>
                    <td>{{ $n['note']->promised_on->format('m/d/Y') }}</td>
                    <td class="r">{{ $m($n['paid_since']) }}</td>
                    <td class="r">{{ $m($n['balance']) }}</td>
                    <td class="b">{{ $n['status'] }}{{ $n['status'] === 'Overdue' ? ' ('.abs($n['days_left']).'d)' : '' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="c muted">No active promissory notes.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="muted">{{ collect($counts)->map(fn ($c, $s) => "{$s}: {$c}")->implode(' · ') }}</p>

    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}.</div>
@endsection
