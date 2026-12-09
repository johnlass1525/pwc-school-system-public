<style>
    .pwc-student-portal h2 { font-size: 1rem; font-weight: 650; margin: 1rem 0 .5rem; }
    .portal-meta { color: var(--gray-600); font-size: .875rem; line-height: 1.45; }
    .dark .portal-meta { color: var(--gray-400); }
    .portal-fields { display: flex; align-items: end; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
    .portal-fields label, .pwc-student-auth-form label { display: block; margin-bottom: .375rem; font-size: .875rem; font-weight: 600; }
    .portal-table { overflow-x: auto; border: 1px solid var(--school-primary-100); border-radius: .5rem; }
    .portal-table table { width: 100%; border-collapse: collapse; text-align: start; font-size: .8125rem; }
    .portal-table :is(th, td) { padding: .375rem .5rem; border-bottom: 1px solid var(--gray-200); vertical-align: top; }
    .portal-table th { color: var(--school-primary-900); background: var(--school-primary-50); font-weight: 650; }
    .portal-table tbody tr:last-child td { border-bottom: 0; }
    .portal-table tbody tr:nth-child(even) { background: color-mix(in srgb, var(--school-primary-50) 40%, white); }
    .dark .portal-table { border-color: var(--gray-700); }
    .dark .portal-table th { color: var(--gray-100); background: var(--gray-800); }
    .dark .portal-table :is(th, td) { border-color: var(--gray-800); }
    .dark .portal-table tbody tr:nth-child(even) { background: rgb(255 255 255 / .02); }
    .portal-table .money { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .portal-facts { display: flex; flex-wrap: wrap; gap: .75rem 1.5rem; margin-bottom: 1rem; }
    .portal-facts dt { color: var(--gray-600); font-size: .8125rem; }
    .dark .portal-facts dt { color: var(--gray-400); }
    .portal-facts dd { margin-top: .25rem; font-weight: 600; }
    .portal-pagination { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; margin-top: 1rem; font-size: .875rem; }
    .portal-pagination a, .portal-sign-in-link { color: var(--school-primary-700); text-decoration: underline; }
    .dark :is(.portal-pagination a, .portal-sign-in-link) { color: var(--school-primary-300); }
    .portal-note { white-space: pre-wrap; }
    .checklist-report {
        --checklist-pass: color-mix(in srgb, #2492d0 17%, transparent);
        --checklist-partial: color-mix(in srgb, #158f76 20%, transparent);
        --checklist-fail: color-mix(in srgb, #e45252 19%, transparent);
        font-size: .875rem;
    }
    .checklist-report h2 { margin: 0 0 1rem; text-align: center; font-size: 1.25rem; }
    .checklist-summary { display: grid; grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr); gap: .75rem 2rem; margin-bottom: 1.25rem; }
    .checklist-summary dl { display: grid; grid-template-columns: max-content minmax(0, 1fr); align-content: start; gap: .35rem 1rem; }
    .checklist-summary dl > div { display: contents; }
    .checklist-summary dt, .checklist-detail { color: var(--gray-600); }
    .checklist-summary dd { font-weight: 600; overflow-wrap: anywhere; }
    .checklist-id { font-variant-numeric: tabular-nums; letter-spacing: .025em; }
    .checklist-detail { display: block; font-size: .75rem; font-weight: 400; }
    .checklist-report h3 { margin-bottom: .5rem; padding: .5rem .75rem; border: 1px solid var(--school-primary-100); border-radius: .375rem; background: var(--school-primary-50); color: var(--school-primary-900); text-align: center; font-weight: 700; }
    .checklist-legend { display: flex; flex-wrap: wrap; gap: .375rem 1rem; margin: .75rem 0; list-style: none; font-size: .75rem; }
    .checklist-legend li { display: flex; align-items: center; gap: .375rem; }
    .checklist-legend li::before { content: ""; width: .75rem; height: .75rem; border: 1px solid var(--gray-400); border-radius: .15rem; background: var(--checklist-highlight); }
    .checklist-passing { --checklist-highlight: var(--checklist-pass); }
    .checklist-partial { --checklist-highlight: var(--checklist-partial); }
    .checklist-failed { --checklist-highlight: var(--checklist-fail); }
    .checklist-table { overflow-x: auto; border: 1px solid var(--gray-200); border-radius: .5rem; }
    .checklist-table table { width: 100%; min-width: 37rem; border-collapse: collapse; font-size: .8125rem; text-align: start; }
    .checklist-table :is(th, td) { padding: .375rem .625rem; border-bottom: 1px solid var(--gray-200); vertical-align: top; }
    .checklist-table tbody tr { background: var(--checklist-highlight, transparent); }
    .checklist-table thead th, .checklist-table .checklist-term th { background: var(--gray-50); font-weight: 700; }
    .checklist-table th[scope="row"] { width: 15%; font-weight: 600; }
    .checklist-table th:last-child:not([colspan]) { width: 22%; }
    .checklist-units, .checklist-grade { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .checklist-units { text-align: end; }
    .checklist-grade { margin-inline-start: .25rem; font-weight: 650; }
    .checklist-totals td { text-align: end; font-size: .75rem; }
    .checklist-totals span { display: inline-block; margin-inline-start: 1rem; }
    .checklist-table tbody:last-child tr:last-child > * { border-bottom: 0; }
    .dark .checklist-report {
        --checklist-pass: color-mix(in srgb, #2492d0 26%, transparent);
        --checklist-partial: color-mix(in srgb, #23a68c 27%, transparent);
        --checklist-fail: color-mix(in srgb, #e45252 25%, transparent);
    }
    .dark .checklist-report h3 { background: var(--gray-800); border-color: var(--gray-700); color: var(--gray-100); }
    .dark :is(.checklist-summary dt, .checklist-detail) { color: var(--gray-300); }
    .dark .checklist-table, .dark .checklist-table :is(th, td) { border-color: var(--gray-700); }
    .dark .checklist-table :is(thead th, .checklist-term th) { background: var(--gray-800); }
    @media (max-width: 700px) {
        .checklist-summary { grid-template-columns: 1fr; }
    }
    .pwc-student-auth-form { display: grid; gap: 1rem; }
    .pwc-student-auth-form .portal-meta { margin-top: .375rem; }
    .portal-error { padding: .625rem .75rem; border-inline-start: 3px solid var(--danger-600); background: var(--danger-50); color: var(--danger-800); font-size: .875rem; }
    .dark .portal-error { background: var(--danger-950); color: var(--danger-200); }
</style>
