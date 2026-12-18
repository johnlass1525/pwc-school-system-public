@php
    $theme = app(\App\Support\SchoolTheme::class);
    $heading = $designation === \App\Modules\HR\Enums\SecurityMaintenanceType::Guard ? 'Guard DTR' : 'Maintenance DTR';
    $pageSize = $orientation === 'landscape' ? 2 : 4;
    $rowsPerCard = $orientation === 'landscape' ? 14 : 28;
    $pages = $cards->flatMap(function (array $card) use ($rowsPerCard): array {
        $parts = array_chunk($card['sessions'], $rowsPerCard) ?: [[]];

        return array_map(fn (array $sessions, int $part): array => [
            'person' => $card['person'],
            'sessions' => $sessions,
            'totalMinutes' => $card['totalMinutes'],
            'part' => $part + 1,
            'parts' => count($parts),
        ], $parts, array_keys($parts));
    })->chunk($pageSize);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ $theme->name() }}</title>
    <style>
        body { margin: 16px auto; padding: 0 12px; max-width: 70rem; font: 12px/1.35 Arial, sans-serif; color: #161616; }
        .print-controls { display: flex; flex-wrap: wrap; gap: .6rem; align-items: end; margin-bottom: 12px; }
        .print-controls label { display: grid; gap: .25rem; }
        .print-controls input, .print-controls button { font: inherit; padding: .45rem .65rem; }
        .print-controls input { width: min(15rem, 80vw); }
        .print-controls button { color: #fff; background: {{ $theme->shade(800, '#711c32') }}; border: 0; border-radius: 4px; cursor: pointer; }
        .dtr-page { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: stretch; }
        .dtr-page.landscape { grid-template-columns: minmax(0, 1fr); }
        .dtr-page + .dtr-page { margin-top: 12px; }
        .dtr-card { border: 1px solid #242424; padding: 8px; min-width: 0; overflow-wrap: anywhere; }
        .dtr-heading { text-align: center; }
        .dtr-heading img { object-fit: contain; }
        .dtr-heading h2 { margin: 2px 0 7px; font-size: 14px; }
        .dtr-card p { margin: 2px 0; }
        .dtr-card table { width: 100%; margin-top: 5px; border-collapse: collapse; font-size: 11px; }
        .dtr-card th, .dtr-card td { border: 1px solid #242424; padding: 2px 3px; text-align: center; }
        .dtr-card th { background: #ffe06e; color: #000; }
        .dtr-card .total { margin-top: 5px; padding: 2px 4px; border: 1px solid #242424; text-align: center; }
        .dtr-card footer { margin-top: 12px; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 5px; text-align: center; }
        .signature-line { display: block; width: 80%; margin: 4px auto 0; border-bottom: 1px solid; height: .5em; }
        .pending { color: #555; }
        @media screen and (max-width: 600px) {
            .dtr-page { grid-template-columns: minmax(0, 1fr); }
        }
        @page { size: legal {{ $orientation }}; margin: 8mm; }
        @media print {
            body { margin: 0; padding: 0; max-width: none; font-size: 8pt; line-height: 1.15; }
            .print-controls { display: none; }
            .dtr-page { break-inside: avoid; }
            .dtr-page + .dtr-page { margin: 0; break-before: page; }
            .dtr-card { padding: 1.5mm; break-inside: avoid; }
            .dtr-heading img { width: 7mm; height: 7mm; }
            .dtr-card p { margin: .35mm 0; }
            .landscape .dtr-person { display: flex; flex-wrap: wrap; gap: 0 5mm; }
            .dtr-heading h2 { margin: 0 0 1mm; font-size: 10pt; }
            .dtr-card table { font-size: 7.5pt; margin-top: 1mm; }
            .dtr-card th, .dtr-card td { padding: .12mm .6mm; }
            .dtr-card th { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .dtr-card tr, .dtr-card footer { break-inside: avoid; }
            .dtr-card footer { font-size: 7pt; margin-top: 1mm; }
            .dtr-card .total { margin-top: 1mm; padding: .35mm; }
        }
    </style>
</head>
<body>
<form class="print-controls" method="get" action="{{ route('documents.security-maintenance-dtr') }}">
    @foreach ($printFilters as $name => $value)
        @if ($value !== null)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach
    <input type="hidden" name="auto_print" value="1">
    <label for="approved-by">Approved by
        <input id="approved-by" name="approved_by" maxlength="160" value="{{ $approvedBy }}">
    </label>
    <button name="orientation" value="portrait">Print 4 Cards / Page</button>
    <button name="orientation" value="landscape">Print 2 Cards / Page</button>
</form>
@forelse ($pages as $page)
    <div @class(['dtr-page', 'landscape' => $orientation === 'landscape'])>
        @foreach ($page as $card)
            <article class="dtr-card">
                <header class="dtr-heading">
                    <img src="{{ $theme->logoUrl() }}" alt="{{ $theme->name() }}" width="40" height="40">
                    <h2>{{ $heading }}</h2>
                </header>
                <div class="dtr-person">
                    <p><strong>Name</strong> {{ $card['person']->full_name }}</p>
                    <p><strong>Designation</strong> {{ strtoupper($designation->getLabel()) }}</p>
                    <p><strong>Cut-off</strong> {{ $from->format('M d, Y') }} – {{ $through->format('M d, Y') }}</p>
                </div>
                @if ($card['parts'] > 1)
                    <p>Card {{ $card['part'] }} of {{ $card['parts'] }}</p>
                @endif
                @if ($holidays->isNotEmpty())
                    <p><strong>Holidays</strong>
                        @foreach ($holidays as $holiday)
                            {{ $holiday['start']->format('M j') }}@if (! $holiday['start']->isSameDay($holiday['end']))–{{ $holiday['end']->format('M j') }}@endif · {{ $holiday['name'] }}@unless ($loop->last) · @endunless
                        @endforeach
                    </p>
                @endif
                <table>
                    <thead><tr><th scope="col">Time In</th><th scope="col">Time Out</th><th scope="col">Duration</th></tr></thead>
                    <tbody>
                    @forelse ($card['sessions'] as $session)
                        <tr>
                            @isset($session['unclassified'])
                                <td colspan="2">Unclassified legacy punch · {{ $session['unclassified'] }}</td>
                                <td>—</td>
                            @else
                                <td @class(['pending' => $session['in'] === null])>{{ $session['in'] ?? 'Missing Time In' }}</td>
                                <td @class(['pending' => $session['out'] === null])>{{ $session['out'] ?? 'Pending' }}</td>
                                <td @class(['pending' => $session['minutes'] === null])>{{ $session['minutes'] === null ? 'Pending' : intdiv($session['minutes'], 1440).'d '.intdiv($session['minutes'] % 1440, 60).'h '.($session['minutes'] % 60).'m' }}</td>
                            @endisset
                        </tr>
                    @empty
                        <tr><td colspan="3">No attendance punches in this period.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if ($card['part'] === $card['parts'])
                    <p class="total"><strong>Total Hours</strong> {{ number_format($card['totalMinutes'] / 60, 2) }} hrs</p>
                    <footer>
                        @foreach (config('hr.security_dtr_verifiers', []) as $verifier)
                            <div>
                                <strong>{{ $verifier }}</strong><br>
                                Checked/Verified By
                                <span class="signature-line"></span>
                                Date Signed
                            </div>
                        @endforeach
                        <div><strong data-approver>{{ $approvedBy ?: '_______________' }}</strong><br>Approved by</div>
                    </footer>
                @endif
            </article>
        @endforeach
    </div>
@empty
    <h1>{{ $heading }}</h1>
    <p>No attendance punches in this period.</p>
@endforelse
<script>
    const approval = document.getElementById('approved-by');
    approval.addEventListener('input', () => {
        for (const signatory of document.querySelectorAll('[data-approver]')) {
            signatory.textContent = approval.value.trim() || '_______________';
        }
    });
    @if ($autoPrint)
        window.addEventListener('load', () => window.print(), { once: true });
    @endif
</script>
</body>
</html>
