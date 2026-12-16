<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quotation Comparison {{ $requisition->number() }} | {{ $theme->name() }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { max-width: 75rem; margin: 1.5rem auto; padding: 0 1rem; color: #20242b; font: 13px/1.4 system-ui, sans-serif; }
        header { display: flex; align-items: center; gap: .8rem; border-bottom: 1px solid #767b83; padding-bottom: .8rem; }
        header img { object-fit: contain; flex-shrink: 0; }
        header button { margin-left: auto; }
        h1, p, dd { margin: 0; }
        h1 { font-size: 1.45rem; }
        dl { display: flex; flex-wrap: wrap; gap: .55rem 1.5rem; margin: .9rem 0 .5rem; }
        dt { font-weight: 650; }
        .purpose, .selection { margin-bottom: .6rem; overflow-wrap: anywhere; }
        .selection { border: 1px solid #757e88; padding: .5rem .65rem; }
        .table-container { overflow-x: auto; }
        table { width: 100%; min-width: 50rem; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #adb5be; padding: .35rem .45rem; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        thead { background: #edf1f5; }
        .selected td { border-top: 2px solid #20242b; border-bottom: 2px solid #20242b; }
        .label { display: block; margin-top: .2rem; font-weight: 700; }
        .amount { text-align: right; font-variant-numeric: tabular-nums; }
        .terms { white-space: pre-line; }
        .item { margin: 0 0 .3rem; }
        .item:last-child { margin: 0; }
        @media print {
            body { max-width: none; margin: 0; padding: 0; font-size: 9pt; }
            button { display: none; }
            .table-container { overflow: visible; }
            table { min-width: 0; }
            thead { display: table-header-group; }
            .item { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <header>
        <img src="{{ $theme->logoUrl() }}" alt="" width="48" height="48">
        <div>
            <p>{{ $theme->name() }}</p>
            <h1>Canvassing Quotation Comparison</h1>
        </div>
        <button type="button" onclick="window.print()">Print</button>
    </header>

    <dl>
        <div><dt>Purchase request</dt><dd>{{ $requisition->number() }}</dd></div>
        <div><dt>Request status</dt><dd>{{ $requisition->status->getLabel() }}</dd></div>
        @if ($requisition->purchaseOrder)
            <div><dt>Purchase order</dt><dd>{{ $requisition->purchaseOrder->number() }}</dd></div>
        @endif
    </dl>

    @if ($requisition->purpose)
        <p class="purpose"><strong>Purpose</strong> {{ $requisition->purpose }}</p>
    @endif

    <div class="selection">
        <p><strong>Selected supplier</strong> {{ $selected?->supplier->name ?? 'None selected' }}</p>
        @if ($selected)
            <p>Quotation {{ $selected->reference }} · ₱{{ number_format($selected->total, 2) }}</p>
            @if ($requisition->quotationSelector || $requisition->quotation_selected_at)
                <p>
                    {{ $requisition->quotationSelector?->name }}
                    {{ $requisition->quotation_selected_at?->format('M j, Y g:i A') }}
                </p>
            @endif
        @endif
    </div>

    <div class="table-container">
        <table aria-label="Supplier quotation comparison">
            <colgroup>
                <col style="width: 18%"><col style="width: 14%"><col style="width: 27%"><col style="width: 10%">
                <col style="width: 8%"><col style="width: 10%"><col style="width: 13%">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col">Supplier</th>
                    <th scope="col">Quotation / date</th>
                    <th scope="col">Item / quantity / unit price</th>
                    <th scope="col" class="amount">Total (PHP)</th>
                    <th scope="col">Lead time</th>
                    <th scope="col">Valid until</th>
                    <th scope="col">Terms</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($quotations as $quotation)
                    @php($isSelected = $quotation->is($selected))
                    <tr @class(['selected' => $isSelected])>
                        <td>
                            {{ $quotation->supplier->name }}
                            @if ($isSelected)
                                <span class="label">Selected supplier</span>
                            @endif
                            @unless ($quotation->isCurrent())
                                <span class="label">Unavailable</span>
                            @endunless
                        </td>
                        <td>{{ $quotation->reference }}<br>{{ $quotation->quoted_on->format('M j, Y') }}</td>
                        <td>
                            @foreach ($quotation->lines as $line)
                                <p class="item">
                                    <strong>{{ $line->requisitionLine->displayName() }}</strong><br>
                                    {{ $line->requisitionLine->quantity }} {{ $line->requisitionLine->unit }}
                                    × ₱{{ number_format($line->unit_cost, 2) }}
                                    @if ($line->offer_details)
                                        <br>{{ $line->offer_details }}
                                    @endif
                                </p>
                            @endforeach
                        </td>
                        <td class="amount">{{ number_format($quotation->total, 2) }}</td>
                        <td>{{ $quotation->delivery_days === null ? '—' : trans_choice('{0} :count days|{1} :count day|[2,*] :count days', $quotation->delivery_days) }}</td>
                        <td>{{ $quotation->valid_until?->format('M j, Y') ?? '—' }}</td>
                        <td class="terms">{{ $quotation->terms ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">No supplier quotations have been recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
