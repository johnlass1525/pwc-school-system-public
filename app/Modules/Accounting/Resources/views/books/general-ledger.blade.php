{{-- General Ledger of one account. --}}
@php $m = fn ($v) => (float) $v != 0 ? number_format((float) $v, 2) : ''; $b = fn ($v) => number_format((float) $v, 2); $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('M j, Y'); @endphp
<x-filament::section>
    @include('accounting::books.styles')
    @if ($ledger)
        <div class="bk-title"><b>{{ $school }}</b>GENERAL LEDGER<br><b>{{ $ledger['account']->label() }}</b><span class="bk-muted">{{ $day($from) }} to {{ $day($to) }} · {{ $ledger['account']->isDebitNormal() ? 'debit' : 'credit' }} balance</span></div>
        <table class="bk-table">
            <thead><tr><th>Date</th><th>Entry no.</th><th>Particulars</th><th>Reference</th><th class="bk-r">Debit</th><th class="bk-r">Credit</th><th class="bk-r">Balance</th></tr></thead>
            <tbody>
                <tr class="bk-sub"><td>{{ $day($from) }}</td><td></td><td>Opening balance</td><td></td><td></td><td></td><td class="bk-r">{{ $b($ledger['opening']) }}</td></tr>
                @forelse ($ledger['rows'] as $row)
                    <tr>
                        <td>{{ $row['date']->format('M j, Y') }}</td>
                        <td><a href="{{ $entryUrl($row['entry_id']) }}" style="text-decoration:underline">{{ $row['entry_no'] }}</a></td>
                        <td>{{ $row['description'] }}@if ($row['memo'])<div class="bk-muted">{{ $row['memo'] }}</div>@endif</td>
                        <td>{{ $row['reference'] }}</td>
                        <td class="bk-r">{{ $m($row['debit']) }}</td>
                        <td class="bk-r">{{ $m($row['credit']) }}</td>
                        <td class="bk-r">{{ $b($row['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="bk-muted">No entries in this period.</td></tr>
                @endforelse
                <tr class="bk-total"><td colspan="4">Totals / closing balance</td><td class="bk-r">{{ $b($ledger['debit']) }}</td><td class="bk-r">{{ $b($ledger['credit']) }}</td><td class="bk-r">{{ $b($ledger['closing']) }}</td></tr>
            </tbody>
        </table>
    @else
        <p class="bk-muted">Choose the account and the period.</p>
    @endif
</x-filament::section>
