@extends('registrar::pdf.layout')
@section('title', 'Discounts and scholarships')
@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Discounts and scholarships</div>
    <p class="c">{{ $term ? $term->schoolYear->name.' '.$term->type->getLabel() : '' }} · {{ $students }} students</p>
    <table class="grid" style="font-size: 9.5px;">
        <thead><tr><th>Student</th><th>Course / level</th><th>Basis</th><th>Date</th><th class="r">Amount</th></tr></thead>
        <tbody>
            @forelse ($groups as $g)
                <tr class="b"><td colspan="5">{{ mb_strtoupper($g['label']) }} ({{ $g['type'] }})</td></tr>
                @foreach ($g['rows'] as $r)
                    <tr>
                        <td style="padding-left: 14px;">{{ $r['enrollment']->student->student_no }} {{ mb_strtoupper($r['enrollment']->student->full_name) }}</td>
                        <td>{{ $r['enrollment']->program?->code ?? '' }} {{ $r['enrollment']->gradeLevel?->name }}</td>
                        <td>{{ $r['detail'] }}</td><td>{{ $r['date']?->format('m/d/Y') }}</td><td class="r">{{ $m($r['amount']) }}</td>
                    </tr>
                @endforeach
                <tr class="b"><td colspan="4" style="padding-left: 14px;">Subtotal ({{ $g['count'] }})</td><td class="r">{{ $m($g['amount']) }}</td></tr>
            @empty
                <tr><td colspan="5" class="c muted">No discounts or scholarships.</td></tr>
            @endforelse
            <tr class="b"><td colspan="4">TOTAL</td><td class="r">{{ $m($total) }}</td></tr>
        </tbody>
    </table>
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
