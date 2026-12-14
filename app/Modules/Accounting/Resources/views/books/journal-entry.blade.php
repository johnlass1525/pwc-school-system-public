{{-- A journal entry: header and its debit / credit lines. --}}
@php
    $entry = $getRecord()->loadMissing(['lines.account', 'lines.student', 'poster', 'reverses', 'reversedBy']);
    $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : '';
@endphp
<x-filament::section>
    @include('accounting::books.styles')
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap:.5rem 1.5rem; margin-bottom:1rem; font-size:.85rem">
        <div><span class="bk-muted">Entry no.</span><br><b>{{ $entry->entry_no }}</b></div>
        <div><span class="bk-muted">Date</span><br><b>{{ $entry->entry_date->format('M j, Y') }}</b></div>
        <div><span class="bk-muted">Source</span><br><b>{{ $entry->sourceLabel() }}</b>{{ $entry->reference ? " · {$entry->reference}" : '' }}</div>
        <div><span class="bk-muted">Posted by</span><br>{{ $entry->poster?->name ?? 'System' }} · {{ $entry->created_at?->format('M j, Y g:i A') }}</div>
        <div style="grid-column: 1 / -1"><span class="bk-muted">Description</span><br>{{ $entry->description }}</div>
        @if ($entry->reverses)
            <div style="grid-column: 1 / -1" class="bk-warn">Reverses {{ $entry->reverses->entry_no }}</div>
        @endif
        @if ($entry->reversedBy)
            <div style="grid-column: 1 / -1" class="bk-warn">Reversed by {{ $entry->reversedBy->entry_no }} on {{ $entry->reversedBy->entry_date->format('M j, Y') }}</div>
        @endif
    </div>
    <table class="bk-table">
        <thead><tr><th>Account</th><th>Memo</th><th class="bk-r">Debit</th><th class="bk-r">Credit</th></tr></thead>
        <tbody>
            @foreach ($entry->lines as $line)
                <tr>
                    <td @class(['bk-indent' => (float) $line->credit > 0])>{{ $line->account?->label() }}</td>
                    <td>{{ $line->memo }}@if ($line->student) <span class="bk-muted">· {{ $line->student->full_name }}</span>@endif</td>
                    <td class="bk-r">{{ $m($line->debit) }}</td>
                    <td class="bk-r">{{ $m($line->credit) }}</td>
                </tr>
            @endforeach
            <tr class="bk-total"><td colspan="2">Total</td><td class="bk-r">{{ number_format((float) $entry->lines->sum('debit'), 2) }}</td><td class="bk-r">{{ number_format((float) $entry->lines->sum('credit'), 2) }}</td></tr>
        </tbody>
    </table>
</x-filament::section>
