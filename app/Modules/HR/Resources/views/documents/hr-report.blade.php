@php($theme = app(\App\Support\SchoolTheme::class))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ $theme->name() }}</title>
    <link rel="icon" href="{{ $theme->logoUrl() }}">
    <style>
        body { margin: 2rem auto; max-width: 80rem; padding: 0 1.25rem; font: 14px/1.45 system-ui, sans-serif; color: #292329; }
        header { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
        h1, p { margin: 0 0 .35rem; }
        .branding { display: flex; align-items: center; gap: .5rem; margin-bottom: .35rem; }
        .branding img { object-fit: contain; }
        h1 { color: {{ $theme->shade(800, '#711c32') }}; font-size: 1.65rem; }
        dl { margin: .6rem 0 0; display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; }
        dl div { display: flex; gap: .4rem; }
        dt { font-weight: 600; }
        dd { margin: 0; }
        button { align-self: flex-start; padding: .6rem 1rem; border: 0; border-radius: .3rem; background: {{ $theme->shade(800, '#711c32') }}; color: #fff; cursor: pointer; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; vertical-align: top; border: 1px solid #d5cdd1; padding: .45rem .55rem; overflow-wrap: anywhere; }
        thead { background: {{ $theme->shade(100, '#f7eaf0') }}; }
        tbody tr:nth-child(even) { background: #faf8f9; }
        @if (isset($reportTotals))
            .pwc-supply-report-totals { max-width: 30rem; margin-block-start: .65rem; }
            .pwc-supply-report-totals caption { text-align: left; font-weight: 700; padding-block-end: .2rem; break-after: avoid; }
            .pwc-supply-report-totals th:first-child { width: 52%; }
            .pwc-supply-report-totals :is(th, td):last-child { text-align: right; }
        @endif
        @page { size: landscape; }
        @media print {
            body { margin: 0; padding: 0; font-size: 10pt; }
            button { display: none; }
            tr { break-inside: avoid; }
            .table-container { overflow: visible; }
        }
        @if ($compactTable ?? false)
            body { max-width: 64rem; }
            header { margin-bottom: .85rem; }
            h1 { font-size: 1.4rem; }
            table { table-layout: fixed; font-size: .8125rem; line-height: 1.25; }
            th, td { box-sizing: border-box; padding: .25rem .4rem; }
            @foreach ($compactColumnWidths ?? [20, 13, 14, 26] as $width)
                th:nth-child({{ $loop->iteration }}) { width: {{ $width }}%; }
            @endforeach
            @page { margin: 10mm; }
            @media print {
                body { max-width: none; }
                header { margin-bottom: 2mm; font-size: 9pt; line-height: 1.25; }
                h1, p, .branding { margin-bottom: 1mm; }
                h1 { font-size: 14pt; }
                .branding img { width: 24px; height: 24px; }
                dl { margin-top: 1.5mm; column-gap: 5mm; }
                table { font-size: 9pt; line-height: 1.2; }
                th, td { padding: .55mm 1.5mm; }
                thead { display: table-header-group; }
            }
        @endif
        @if ($wideReportTable ?? false)
            body { max-width: 84rem; }
            .table-container + .table-container { margin-block-start: .75rem; }
            .pwc-wide-supply-report { min-width: 60rem; font-variant-numeric: tabular-nums; }
            .pwc-wide-supply-report th:first-child { width: 18%; }
            .pwc-wide-supply-report th:nth-child(2) { width: 6%; }
            .pwc-wide-supply-report th:last-child { width: 9%; }
            .pwc-wide-supply-report :is(th, td):nth-child(n + 3) { text-align: right; }
            .pwc-wide-supply-report :is(th, td):last-child { font-weight: 700; }
            @page { size: landscape; margin: 6mm; }
            @media print {
                body { width: auto; max-width: none; margin: 0; padding: 0; }
                header { margin-bottom: 2mm; font-size: 8pt; }
                h1 { font-size: 12pt; }
                .branding img { width: 20px; height: 20px; }
                .table-container + .table-container { break-before: page; margin: 0; }
                .pwc-wide-supply-report {
                    width: 100%;
                    min-width: 0;
                    max-width: 100%;
                    table-layout: fixed;
                    font: 6.5pt/1.1 Arial, sans-serif;
                }
                .pwc-wide-supply-report th:first-child { width: 16%; }
                .pwc-wide-supply-report th:nth-child(2) { width: 5%; }
                .pwc-wide-supply-report th:last-child { width: 8.5%; }
                .pwc-wide-supply-report td:nth-child(n + 3):not(:last-child) { font-size: 6pt; }
                .pwc-wide-supply-report :is(th, td) {
                    padding: .4mm .45mm;
                    border-width: .4pt;
                }
            }
        @endif
        @if (isset($reportColumnGroups))
            @media print {
                .pwc-wide-supply-report {
                    width: min(100%, calc(72mm + var(--month-count) * 16mm));
                    font-size: 6pt;
                }
                .pwc-wide-supply-report th:first-child { width: 38mm; }
                .pwc-wide-supply-report th:nth-child(2) { width: 12mm; }
                .pwc-wide-supply-report th:last-child { width: 22mm; }
                .pwc-wide-supply-report :is(th, td) { padding: .25mm .35mm; }
            }
        @endif
    </style>
</head>
<body>
    <header>
        <div>
            <div class="branding"><img src="{{ $theme->logoUrl() }}" alt="" width="32" height="32"> {{ $theme->name() }}</div>
            <h1>{{ $title }}</h1>
            <p>Generated {{ now()->format('M j, Y') }}</p>
            @if ($filterLabels)
                <dl>
                    @foreach ($filterLabels as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </div>
        <button type="button" onclick="window.print()">Print report</button>
    </header>
    @foreach ($reportColumnGroups ?? [$columns] as $tableColumns)
        <div class="table-container">
            <table
                @class(['pwc-wide-supply-report' => $wideReportTable ?? false])
                @if (isset($reportColumnGroups)) style="--month-count: {{ count($tableColumns) - 3 }}" @endif
            >
                <thead>
                    <tr>
                        @foreach ($tableColumns as $label)
                            <th scope="col">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            @foreach ($tableColumns as $field => $label)
                                <td>{{ $row[$field] ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($tableColumns) }}">No matching records.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach
    @isset($reportTotals)
        @include('payroll::supply-report-totals', ['totals' => $reportTotals, 'totalsTitle' => $reportTotalsTitle ?? null])
    @endisset
</body>
</html>
