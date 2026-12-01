@extends('registrar::pdf.layout')

@section('title', 'Student ledger')

@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp

    @include('registrar::pdf.partials.header')

    <div class="doc-title">Student's ledger</div>

    <table class="info" style="margin-bottom: 10px;">
        <tr>
            <td><span class="label">Student ID</span><br><b>{{ $student->student_no }}</b></td>
            <td><span class="label">Student name</span><br><b>{{ mb_strtoupper($student->full_name) }}</b></td>
            <td class="r"><span class="label">Balance (PHP)</span><br><b style="font-size: 14px;">{{ $m($accounts->sum('balance')) }}</b></td>
        </tr>
    </table>

    <table class="grid">
        <thead><tr><th style="width: 11%;">Date</th><th>Particulars</th><th style="width: 15%;">Collected by</th><th class="r" style="width: 12%;">Debit</th><th class="r" style="width: 12%;">Credit</th><th class="r" style="width: 12%;">Balance</th></tr></thead>
        <tbody>
            @forelse ($accounts as $a)
                <tr><td colspan="6" class="b" style="background: #f3f3f3;">{{ $a['enrollment']->term->name }} &middot; {{ $a['enrollment']->gradeLevel?->name }}{{ $a['enrollment']->program ? ' · '.$a['enrollment']->program->code : '' }}</td></tr>
                @forelse ($entries[$a['enrollment']->id] ?? [] as $row)
                    <tr @if ($row['cancelled']) style="color: #999; text-decoration: line-through;" @endif>
                        <td>{{ $row['date']?->format('n/j/Y') }}</td>
                        <td>{{ $row['particulars'] }}</td>
                        <td>{{ $row['collected_by'] }}</td>
                        <td class="r">{{ $row['debit'] > 0 ? $m($row['debit']) : '' }}</td>
                        <td class="r">{{ $row['credit'] > 0 ? $m($row['credit']) : '' }}</td>
                        <td class="r">{{ $m($row['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Not assessed and no payments.</td></tr>
                @endforelse
            @empty
                <tr><td colspan="6" class="muted">No enrollments.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos. A negative balance is an overpayment.</div>
@endsection
