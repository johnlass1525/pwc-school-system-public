@extends('registrar::pdf.layout')
@section('title', 'General journal')
@section('content')
    @php $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : ''; @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">General journal</div>
    <p class="c">{{ \Illuminate\Support\Carbon::parse($from)->format('F j, Y') }} to {{ \Illuminate\Support\Carbon::parse($to)->format('F j, Y') }}</p>
    <table class="grid" style="font-size: 9px;">
        <thead><tr><th style="width: 9%;">Date</th><th style="width: 12%;">Entry no.</th><th>Account / particulars</th><th class="r" style="width: 13%;">Debit</th><th class="r" style="width: 13%;">Credit</th></tr></thead>
        <tbody>
            @forelse ($entries as $entry)
                @foreach ($entry->lines->sortBy(fn ($l) => (float) $l->debit > 0 ? 0 : 1) as $line)
                    <tr>
                        <td>{{ $loop->first ? $entry->entry_date->format('m/d/Y') : '' }}</td>
                        <td>{{ $loop->first ? $entry->entry_no : '' }}</td>
                        <td @if ((float) $line->credit > 0) style="padding-left: 22px;" @endif>{{ $line->account?->code }} {{ $line->account?->name }}{{ $line->student ? ' - '.$line->student->full_name : '' }}</td>
                        <td class="r">{{ $m($line->debit) }}</td><td class="r">{{ $m($line->credit) }}</td>
                    </tr>
                @endforeach
                <tr><td></td><td></td><td class="muted" style="padding-left: 22px;"><i>{{ $entry->description }}{{ $entry->reference ? ' ('.$entry->reference.')' : '' }}</i></td><td></td><td></td></tr>
            @empty
                <tr><td colspan="5" class="c muted">No entries in this period.</td></tr>
            @endforelse
            <tr class="b"><td colspan="3">TOTAL ({{ $entries->count() }} entries)</td><td class="r">{{ number_format($debit, 2) }}</td><td class="r">{{ number_format($credit, 2) }}</td></tr>
        </tbody>
    </table>
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
