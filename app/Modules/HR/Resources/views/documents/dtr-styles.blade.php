<style>
    .edtr-dtr-report {
        --dtr-border: #d6dce0;
        --dtr-heading: #eef2f4;
        --dtr-muted: #f3f7f7;
        --dtr-holiday: #f8efda;
        --dtr-accent: var(--school-primary-800, #63273c);
        color: #202830;
        background: #fff;
        border: 1px solid var(--dtr-border);
        border-radius: .625rem;
        padding: 1rem;
        font: .875rem/1.4 system-ui, sans-serif;
    }
    .dark .edtr-dtr-report {
        --dtr-border: #4a555d;
        --dtr-heading: #2a353d;
        --dtr-muted: #25373a;
        --dtr-holiday: #453a27;
        --dtr-accent: var(--school-primary-300, #efaec2);
        color: #f1f4f5;
        background: #1b252a;
    }
    .dtr-result-header, .dtr-employee-header, .dtr-employee-footer {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: .25rem 1rem;
    }
    .edtr-dtr-report :is(h2, h3, p, dl, dd) { margin: 0; }
    .dtr-heading-content { display: flex; align-items: center; gap: .5rem; }
    .dtr-logo { width: 44px; height: 44px; flex: none; object-fit: contain; }
    .dtr-school-name { font-weight: 700; }
    .dtr-result-header { border-block-end: 2px solid var(--dtr-accent); padding-block-end: .625rem; }
    .dtr-result-header h2 { color: var(--dtr-accent); font-size: 1.2rem; font-weight: 700; }
    .dtr-result-meta, .dtr-empty, .dtr-pagination { margin-block: .65rem; }
    .dtr-holidays { margin-block-end: .65rem; font-size: .8rem; }
    .dtr-holidays h3 { font-weight: 650; }
    .dtr-holidays ul { display: flex; flex-wrap: wrap; gap: .2rem 1rem; margin: .2rem 0 0; padding: 0; list-style: none; }
    .dtr-holidays time { font-weight: 600; }
    .dtr-employee { margin-block-start: .9rem; }
    .dtr-inline-detail .dtr-employee { margin: .5rem; }
    .dtr-employee-header { margin-block-end: .4rem; }
    .dtr-employee-header h3 { font-size: 1rem; font-weight: 700; }
    .dtr-employee-footer { margin-block-start: .35rem; font-size: .73rem; }
    .dtr-table-wrap { overflow-x: auto; }
    .dtr-table { width: 100%; border-collapse: collapse; text-align: start; font-size: .8rem; }
    .dtr-detail-table { min-width: 52rem; }
    .dtr-table :is(th, td) { padding: .32rem .4rem; border: 1px solid var(--dtr-border); vertical-align: top; }
    .dtr-table th { font-weight: 650; }
    .dtr-table :is(thead, tfoot) { background: var(--dtr-heading); }
    .dtr-detail-table thead th { text-align: center; vertical-align: middle; }
    .dtr-day-muted { background: var(--dtr-muted); }
    .dtr-holiday-row { background: var(--dtr-holiday); }
    .dtr-number { text-align: end; font-variant-numeric: tabular-nums; }
    .dtr-clock, .dtr-date { white-space: nowrap; }
    .dtr-exception-summary, .dtr-exception-summary div { display: flex; flex-wrap: wrap; gap: .2rem .75rem; }
    .dtr-exception-summary { margin-block-start: .45rem; }
    .dtr-exception-summary dt { font-weight: 650; }

    @media print {
        @page { size: {{ (int) ($employeesPerSheet ?? 1) === 2 ? 'A3' : 'A4' }} landscape; margin: 8mm; }
        body.dtr-print-document {
            margin: 0 !important;
            padding: 0 !important;
            max-width: none !important;
            color: #151515;
            background: #fff;
        }
        .edtr-dtr-report .dtr-screen-only { display: none !important; }
        .edtr-dtr-report {
            --dtr-border: #78838a;
            --dtr-heading: #edf0f2;
            --dtr-muted: #f0f5f5;
            --dtr-holiday: #f8efda;
            --dtr-accent: #1b2326;
            padding: 0;
            color: #151515;
            background: white;
            border: 0;
            font-size: 9pt;
            print-color-adjust: exact;
        }
        .edtr-dtr-report:not(.dtr-summary-report) > :is(.dtr-result-header, .dtr-result-meta) { display: none; }
        .dtr-logo { width: 10mm; height: 10mm; }
        .dtr-sheet { break-before: page; }
        .dtr-sheet:first-of-type { break-before: auto; }
        .dtr-sheet-paired { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 6mm; }
        .dtr-employee { margin: 0; }
        .dtr-summary-report .dtr-employee { margin-block-start: 4mm; }
        .dtr-table-wrap { overflow: visible; }
        .dtr-employee-header { break-after: avoid; }
        .dtr-employee-header h3 { font-size: 10pt; }
        .dtr-table { min-width: 0; font-size: 7.5pt; line-height: 1.2; }
        .dtr-table :is(th, td) { padding: .34mm .8mm; }
        .dtr-table tr { break-inside: avoid; }
    }
</style>
