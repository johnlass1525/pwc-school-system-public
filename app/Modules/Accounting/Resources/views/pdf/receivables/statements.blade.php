@extends('registrar::pdf.layout')

@section('title', 'Statement of account')

@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); @endphp

    @forelse ($statements as $s)
        @php $a = $s['account']; $e = $a['enrollment']; @endphp
        <div @if (! $loop->last) class="page-break" @endif>
            @include('registrar::pdf.partials.header')
            <div class="doc-title">Statement of account</div>

            <table class="info" style="margin-bottom: 8px;">
                <tr>
                    <td><span class="label">Student ID</span><br><b>{{ $e->student->student_no }}</b></td>
                    <td><span class="label">Name</span><br><b>{{ mb_strtoupper($e->student->full_name) }}</b></td>
                    <td><span class="label">School year / semester</span><br><b>{{ $e->term->schoolYear->name }} {{ $e->term->type->getLabel() }}</b></td>
                </tr>
                <tr>
                    <td><span class="label">Course / level</span><br>{{ $e->program?->code ?? '' }} {{ $e->gradeLevel?->name }}</td>
                    <td><span class="label">Section</span><br>{{ $e->section?->name ?? '-' }}</td>
                    <td><span class="label">Statement date</span><br>{{ today()->format('F j, Y') }}</td>
                </tr>
            </table>

            <table class="grid" style="width: 60%; margin-bottom: 8px;">
                <tbody>
                    <tr><td>Total assessment</td><td class="r">{{ $m($a['gross']) }}</td></tr>
                    @if ($a['scheme_discount'] > 0)<tr><td>Less: payment scheme discount</td><td class="r">({{ $m($a['scheme_discount']) }})</td></tr>@endif
                    @if ($a['credits'] > 0)<tr><td>Less: discounts and scholarships</td><td class="r">({{ $m($a['credits']) }})</td></tr>@endif
                    @if ($a['charges'] > 0)<tr><td>Add: other charges</td><td class="r">{{ $m($a['charges']) }}</td></tr>@endif
                    <tr><td>Less: payments</td><td class="r">({{ $m($a['paid']) }})</td></tr>
                    <tr class="b"><td>Balance this semester</td><td class="r">{{ $m($a['balance']) }}</td></tr>
                    @if ($s['old_accounts'] != 0)<tr><td>Balance of previous semesters</td><td class="r">{{ $m($s['old_accounts']) }}</td></tr>@endif
                    <tr class="b"><td>TOTAL BALANCE</td><td class="r">{{ $m($s['total_due']) }}</td></tr>
                </tbody>
            </table>

            <p class="b" style="margin: 6px 0 3px;">Installments</p>
            <table class="grid">
                <thead><tr><th>Installment</th><th>Due date</th><th class="r">Amount</th><th class="r">Paid</th><th class="r">Unpaid</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($a['schedule'] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td><td>{{ $row['due_on']?->format('F j, Y') ?? 'Upon assessment' }}</td>
                            <td class="r">{{ $m($row['amount']) }}</td><td class="r">{{ $m($row['paid']) }}</td><td class="r">{{ $m($row['remaining']) }}</td>
                            <td>{{ $row['remaining'] <= 0 ? 'Paid' : (($row['due_on'] === null || ! $row['due_on']->isFuture()) ? 'DUE' : 'Not yet due') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($s['payments']->isNotEmpty())
                <p class="b" style="margin: 8px 0 3px;">Payments received</p>
                <table class="grid">
                    <thead><tr><th>Date</th><th>OR no.</th><th>Particulars</th><th class="r">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($s['payments'] as $line)
                            <tr><td>{{ $line->payment->paid_on->format('m/d/Y') }}</td><td>{{ $line->payment->or_no }}</td><td>{{ $line->description }}</td><td class="r">{{ $m($line->amount) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <table class="grid" style="margin-top: 10px;">
                <tr class="b">
                    <td style="font-size: 12px;">AMOUNT DUE NOW{{ $s['account']['next_due'] && $s['due_now'] > 0 && $a['overdue'] <= 0 && $s['old_accounts'] <= 0 ? ' (on or before '.$a['next_due']->format('F j, Y').')' : '' }}</td>
                    <td class="r" style="font-size: 12px; width: 30%;">PHP {{ $m($s['due_now']) }}</td>
                </tr>
            </table>
            <p class="muted" style="margin-top: 6px;">Please present this statement when paying at the cashier. If payment has been made, please disregard this notice. For questions on your account, please see the Accounting office.</p>
        </div>
    @empty
        <p class="c muted">No statements for these filters.</p>
    @endforelse

    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
