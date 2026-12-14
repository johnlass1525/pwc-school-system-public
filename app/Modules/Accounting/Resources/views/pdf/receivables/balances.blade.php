@extends('registrar::pdf.layout')

@section('title', 'Students with balances')

@section('content')
    @php $m = fn ($v) => $v > 0 ? number_format((float) $v, 2) : ''; @endphp
    @include('registrar::pdf.partials.header')

    <div class="doc-title">List of students with balances (aging)</div>
    <p class="c">{{ $heading }} · as of {{ today()->format('F j, Y') }}</p>

    <table class="grid" style="font-size: 9px;">
        <thead><tr>
            <th style="width: 3%;">#</th><th>Student</th><th>Course / level · section</th>@if ($allTerms)<th>Semester</th>@endif
            <th class="r">Balance</th>@foreach ($buckets as $label)<th class="r">{{ $label }}</th>@endforeach<th>Oldest due</th>
        </tr></thead>
        <tbody>
            @forelse ($accounts as $a)
                @php $e = $a['enrollment']; @endphp
                <tr>
                    <td class="r">{{ $loop->iteration }}</td>
                    <td>{{ $e->student->student_no }} {{ mb_strtoupper($e->student->full_name) }}</td>
                    <td>{{ $e->program?->code ?? $e->gradeLevel?->name }}{{ $e->program ? ' '.$e->gradeLevel?->name : '' }}{{ $e->section ? ' · '.$e->section->name : '' }}</td>
                    @if ($allTerms)<td>{{ $e->term->schoolYear->name }} {{ $e->term->type->getLabel() }}</td>@endif
                    <td class="r b">{{ number_format($a['balance'], 2) }}</td>
                    @foreach ($buckets as $key => $label)<td class="r">{{ $m($a['aging'][$key]) }}</td>@endforeach
                    <td>{{ $a['oldest_due']?->format('m/d/Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 5 + count($buckets) + ($allTerms ? 1 : 0) }}" class="c muted">No students with a balance.</td></tr>
            @endforelse
            <tr class="b">
                <td colspan="{{ $allTerms ? 4 : 3 }}">TOTAL ({{ $totals['accounts'] }})</td>
                <td class="r">{{ number_format($totals['balance'], 2) }}</td>
                @foreach ($buckets as $key => $label)<td class="r">{{ number_format($totals['aging'][$key], 2) }}</td>@endforeach
                <td></td>
            </tr>
        </tbody>
    </table>

    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Aging by installment due date; an installment without a due date counts from the assessment date.</div>
@endsection
