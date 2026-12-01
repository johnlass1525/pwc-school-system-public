@extends('registrar::pdf.layout')

@section('title', 'Faculty load')

@section('content')
    @php $n = fn ($v) => number_format((float) $v, 1); @endphp

    @include('registrar::pdf.partials.header')

    <div class="doc-title">List of subjects faculty can teach</div>

    <table class="info" style="margin-bottom: 10px;">
        <tr>
            <td style="width: 50%;"><span class="label">Employee ID</span><br><span class="b">{{ $employee->employee_no }}</span></td>
            <td><span class="label">Employment status</span><br>{{ $employee->employment_status?->getLabel() }}</td>
        </tr>
        <tr>
            <td><span class="label">Employee name</span><br><span class="b">{{ $employee->full_name }}</span></td>
            <td><span class="label">Employment type</span><br>{{ $employee->position?->title ?? '-' }}</td>
        </tr>
        <tr>
            <td><span class="label">College / department</span><br>{{ $employee->department?->name ?? '-' }}</td>
            <td><span class="label">Maximum load units</span><br><span class="b">{{ $employee->max_load_units !== null ? $n($employee->max_load_units) : 'Not set' }}</span></td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr><th style="width: 35%;">Subject group</th><th style="width: 18%;">Subject code</th><th>Subject title</th></tr>
        </thead>
        <tbody>
            @forelse ($subjects as $s)
                <tr><td>{{ $s->subject_group }}</td><td>{{ $s->code }}</td><td>{{ $s->name }}</td></tr>
            @empty
                <tr><td colspan="3" class="c muted">No subjects listed yet.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($term)
        <div class="doc-title" style="margin-top: 18px;">List of subjects currently handled</div>
        <table class="info" style="margin-bottom: 6px;">
            <tr>
                <td>School year: <span class="b">{{ $term->schoolYear->name }}</span></td>
                <td>Term: <span class="b">{{ $term->type->getLabel() }}</span></td>
                <td class="r">Current load: <span class="b">{{ $n($load) }} units</span>
                    @if ($employee->max_load_units !== null) of {{ $n($employee->max_load_units) }} @endif
                </td>
            </tr>
        </table>
        <table class="grid">
            <thead>
                <tr><th>Subject code</th><th>Subject title</th><th>Lec/Lab units</th><th>Part</th><th>Section</th><th>Schedule</th><th>Room #</th></tr>
            </thead>
            <tbody>
                @forelse ($schedules as $c)
                    <tr>
                        <td>{{ $c->subject->code }}</td>
                        <td>{{ $c->subject->name }}</td>
                        <td class="c">{{ $n($c->subject->lec_units) }}/{{ $n($c->subject->lab_units) }}</td>
                        <td class="c">{{ $c->component->getLabel() }}</td>
                        <td>{{ $c->section->name }}</td>
                        <td>{{ $c->schedule_text }}@if ($c->subject_term) ({{ $c->subject_term->getLabel() }})@endif</td>
                        <td>{{ $c->room?->code ?? 'TBA' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="c muted">No classes this semester.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <p class="muted" style="margin-top: 14px;">Printed {{ now()->format('F j, Y g:i A') }}</p>
@endsection
