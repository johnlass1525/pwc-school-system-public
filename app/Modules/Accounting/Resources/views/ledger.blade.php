@php
    $m = fn ($v) => number_format((float) $v, 2);
@endphp
@include('accounting::partials.styles')

<div class="fees-box">
    @foreach ($pending ?? [] as $p)
        <div class="fees-note">Downpayment of {{ $m($p['amount']) }} for {{ $p['term']?->name }}: not enrolled yet. It goes on that term's account once enrolled.</div>
    @endforeach

    @if ($rows === [] && $opening === null)
        <p class="fees-muted">No ledger entries. Choose the SY-term, or tick "Show ledger from start".</p>
    @else
        <div style="overflow-x: auto;">
            <table class="fees-table ledger">
                <thead>
                    <tr><th style="width: 9rem;">Date</th><th>Particulars</th><th>Collected by</th><th class="r">Debit</th><th class="r">Credit</th><th class="r">Balance</th></tr>
                </thead>
                <tbody>
                    @if ($opening !== null)
                        <tr class="muted"><td></td><td></td><td></td><td></td><td class="r">OLD ACCOUNTS</td><td class="r">{{ $m($opening) }}</td></tr>
                    @endif
                    @php $lastDate = null; @endphp
                    @foreach ($rows as $row)
                        @if (isset($row['heading']))
                            <tr class="group"><td colspan="6">{{ $row['heading'] }}</td></tr>
                            @php $lastDate = null; @endphp
                            @continue
                        @endif
                        @php $date = $row['date']?->format('n/j/Y'); @endphp
                        <tr @class(['cancelled' => $row['cancelled']])>
                            <td>{{ $date !== $lastDate ? $date : '' }}</td>
                            <td>{{ $row['particulars'] }}</td>
                            <td>{{ $row['collected_by'] }}</td>
                            <td class="r">{{ $row['debit'] > 0 ? $m($row['debit']) : '' }}</td>
                            <td class="r">{{ $row['credit'] > 0 || $row['cancelled'] ? $m($row['credit']) : '' }}</td>
                            <td class="r">{{ $m($row['balance']) }}</td>
                        </tr>
                        @php $lastDate = $date; @endphp
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="fees-muted">Total balance, all terms: <strong>{{ $m($balance) }}</strong>. A negative balance is an overpayment.</p>
    @endif
</div>
