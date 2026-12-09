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
    .pwc-student-auth-form { display: grid; gap: 1rem; }
    .pwc-student-auth-form .portal-meta { margin-top: .375rem; }
    .portal-error { padding: .625rem .75rem; border-inline-start: 3px solid var(--danger-600); background: var(--danger-50); color: var(--danger-800); font-size: .875rem; }
    .dark .portal-error { background: var(--danger-950); color: var(--danger-200); }
</style>
