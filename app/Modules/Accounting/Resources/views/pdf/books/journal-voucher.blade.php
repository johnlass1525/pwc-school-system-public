@extends('registrar::pdf.layout')
@section('title', 'Journal voucher')
@section('content')
    @php $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : ''; @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Journal voucher</div>
    <table class="info" style="margin-bottom: 8px;">
        <tr>
            <td><span class="label">Entry no.</span><br><b>{{ $entry->entry_no }}</b></td>
            <td><span class="label">Date</span><br><b>{{ $entry->entry_date->format('F j, Y') }}</b></td>
            <td><span class="label">Source</span><br>{{ $entry->sourceLabel() }}{{ $entry->reference ? ' · '.$entry->reference : '' }}</td>
        </tr>
        <tr><td colspan="3"><span class="label">Particulars</span><br>{{ $entry->description }}</td></tr>
        @if ($entry->reverses)<tr><td colspan="3"><b>Reverses {{ $entry->reverses->entry_no }}</b></td></tr>@endif
        @if ($entry->reversedBy)<tr><td colspan="3"><b>Reversed by {{ $entry->reversedBy->entry_no }} on {{ $entry->reversedBy->entry_date->format('F j, Y') }}</b></td></tr>@endif
    </table>
    <table class="grid">
        <thead><tr><th style="width: 12%;">Code</th><th>Account</th><th>Memo</th><th class="r" style="width: 16%;">Debit</th><th class="r" style="width: 16%;">Credit</th></tr></thead>
        <tbody>
            @foreach ($entry->lines as $line)
                <tr>
                    <td>{{ $line->account?->code }}</td>
                    <td @if ((float) $line->credit > 0) style="padding-left: 22px;" @endif>{{ $line->account?->name }}</td>
                    <td>{{ $line->memo }}{{ $line->student ? ' · '.$line->student->full_name : '' }}</td>
                    <td class="r">{{ $m($line->debit) }}</td><td class="r">{{ $m($line->credit) }}</td>
                </tr>
            @endforeach
            <tr class="b"><td colspan="3">TOTAL</td><td class="r">{{ number_format((float) $entry->lines->sum('debit'), 2) }}</td><td class="r">{{ number_format((float) $entry->lines->sum('credit'), 2) }}</td></tr>
        </tbody>
    </table>
    <table style="width: 100%; margin-top: 36px;">
        <tr>
            <td style="width: 31%;">Prepared by:<br><br><br><b>{{ mb_strtoupper($entry->poster?->name ?? 'System (automatic posting)') }}</b></td>
            <td style="width: 3%;"></td>
            <td style="width: 31%;">Checked by:<br><br><br>________________________</td>
            <td style="width: 3%;"></td>
            <td style="width: 32%;">Approved by:<br><br><br>________________________</td>
        </tr>
    </table>
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Posted {{ $entry->created_at?->format('F j, Y g:i A') }}.</div>
@endsection
