<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $order->number() }} | {{ $theme->name() }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        body { max-width: 50rem; margin: 2rem auto; padding: 0 1rem; color: #20242b; font: 14px/1.45 system-ui, sans-serif; }
        header { display: flex; align-items: center; gap: 1rem; border-bottom: 1px solid #767b83; padding-bottom: 1rem; }
        header img { object-fit: contain; flex-shrink: 0; }
        header button { margin-left: auto; }
        h1, p, dl, dd { margin: 0; }
        h1 { font-size: 1.45rem; }
        dl { display: grid; grid-template-columns: repeat(2, 1fr); gap: .7rem 1rem; margin: 1.25rem 0; }
        dt { font-weight: 650; }
        dd, td { overflow-wrap: anywhere; }
        .address, .terms { white-space: pre-line; }
        .terms { margin-top: 1rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bec4cc; padding: .4rem .5rem; text-align: left; vertical-align: top; }
        thead, tfoot { background: #f1f3f5; }
        .amount { text-align: right; white-space: nowrap; }
        .cancelled { margin: 1rem 0; font-weight: 700; }
        footer { margin-top: 2rem; display: flex; gap: 2rem; flex-wrap: wrap; }
        @media (max-width: 35rem) { dl { grid-template-columns: 1fr; } th, td { padding: .3rem; } }
        @media print {
            body { max-width: none; margin: 0; padding: 0; font-size: 10pt; }
            button { display: none; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <header>
        <img src="{{ $theme->logoUrl() }}" alt="" width="54" height="54">
        <div>
            <p>{{ $theme->name() }}</p>
            <h1>Purchase Order {{ $order->number() }}</h1>
        </div>
        <button type="button" onclick="window.print()">Print</button>
    </header>

    @if ($order->cancellation_reason)
        <p class="cancelled">Cancelled · {{ $order->cancellation_reason }}</p>
    @endif

    <dl>
        <div><dt>Supplier</dt><dd>{{ $order->supplier_name }}</dd><dd class="address">{{ $order->supplier_address }}</dd></div>
        <div><dt>Order date</dt><dd>{{ $order->ordered_on->format('M j, Y') }}</dd></div>
        <div><dt>Purchase request</dt><dd>{{ $order->requisition->number() }}</dd></div>
        <div><dt>Expected delivery</dt><dd>{{ $order->expected_on?->format('M j, Y') ?? '—' }}</dd></div>
        @if ($order->quotation_reference)
            <div><dt>Quotation reference</dt><dd>{{ $order->quotation_reference }}</dd></div>
        @endif
    </dl>

    <table>
        <thead>
            <tr><th>Item code</th><th>Description</th><th>Quantity</th><th>Unit</th><th class="amount">Unit cost (PHP)</th><th class="amount">Amount (PHP)</th></tr>
        </thead>
        <tbody>
            @php($offers = $order->quotation?->lines->pluck('offer_details', 'warehouse_request_line_id'))
            @foreach ($order->lines as $line)
                <tr>
                    <td>{{ $line->item_code }}</td>
                    <td>
                        {{ $line->item_name }}
                        @if ($line->requisitionLine->specifications)
                            <br>{{ $line->requisitionLine->specifications }}
                        @endif
                        @if (filled($offer = $offers?->get($line->warehouse_request_line_id)))
                            <br>{{ $offer }}
                        @endif
                    </td>
                    <td>{{ $line->quantity }}</td><td>{{ $line->unit }}</td>
                    <td class="amount">{{ number_format($line->unit_cost, 2) }}</td>
                    <td class="amount">{{ number_format($line->total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr><th colspan="5" class="amount">Total (PHP)</th><td class="amount">{{ number_format($order->total, 2) }}</td></tr></tfoot>
    </table>

    @if ($order->terms)
        <p class="terms"><strong>Terms and delivery instructions</strong><br>{{ $order->terms }}</p>
    @endif

    <footer>
        <p><strong>Requested purchase approved by</strong><br>{{ $order->requisition->reviewer?->name ?? '—' }}</p>
        <p><strong>Ordered by</strong><br>{{ $order->buyer?->name ?? '—' }}</p>
    </footer>
</body>
</html>
