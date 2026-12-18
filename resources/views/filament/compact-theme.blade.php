{{-- Compact sidebar + dashboard styles (injected at HEAD_END by AdminPanelProvider; no build step needed). --}}
@include('filament.branding-colors')

<style>
    /* ---------- Sidebar: tighter, smaller, organized ---------- */
    .fi-sidebar-nav { padding: 0.75rem 0.625rem; row-gap: 0.75rem; }
    .fi-sidebar-nav-groups { row-gap: 0.625rem; }
    .fi-sidebar-group { row-gap: 0.125rem; }
    .fi-sidebar-group-btn { padding: 0.25rem 0.5rem; }
    .fi-sidebar-group-label {
        font-size: 0.6875rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: rgb(107 114 128);
    }
    .dark .fi-sidebar-group-label { color: rgb(156 163 175); }
    .fi-sidebar-group-items { row-gap: 0.0625rem; }
    :is([data-group-label="Asset & Inventory"], [data-group-label="Procurement"], [data-group-label="Security & Maintenance Management"]) .fi-sidebar-item-btn > .fi-sidebar-item-grouped-border {
        display: none;
    }
    .fi-sidebar-item-btn { padding: 0.3125rem 0.5rem; column-gap: 0.625rem; border-radius: 0.375rem; }
    .fi-sidebar-item-label { font-size: 0.8125rem; line-height: 1.15rem; }
    .fi-sidebar-item-icon { width: 1.05rem; height: 1.05rem; }
    .fi-sidebar-header { height: 3.25rem; }
    .pwc-panel-brand { display: flex; align-items: center; gap: 0.5rem; min-width: 0; font-size: 0.85rem; font-weight: 700; }
    .pwc-panel-brand img { flex: none; object-fit: contain; }
    .pwc-panel-brand span { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
    .fi-topbar { min-height: 3.25rem; }
    /* Thin divider between groups so sections read clearly */
    .fi-sidebar-nav-groups > .fi-sidebar-group + .fi-sidebar-group {
        border-top: 1px solid rgb(229 231 235 / 0.8);
        padding-top: 0.5rem;
    }
    .dark .fi-sidebar-nav-groups > .fi-sidebar-group + .fi-sidebar-group { border-top-color: rgb(255 255 255 / 0.08); }

    .pwc-sidebar-section-toggle { cursor: pointer; list-style: none; }
    .pwc-sidebar-section-toggle > .fi-sidebar-item-label { text-transform: uppercase; }
    .pwc-sidebar-section-toggle::-webkit-details-marker { display: none; }
    .pwc-sidebar-section-toggle:focus-visible { outline: 2px solid currentColor; outline-offset: -2px; }
    .pwc-sidebar-section-chevron { display: flex; flex: none; }
    .pwc-sidebar-section-chevron .fi-icon { width: 0.875rem; height: 0.875rem; }
    .pwc-sidebar-section[open] .pwc-sidebar-section-chevron { transform: rotate(180deg); }
    .pwc-sidebar-subsection-toggle { cursor: pointer; list-style: none; }
    .pwc-sidebar-subsection-toggle::-webkit-details-marker { display: none; }
    .pwc-sidebar-section .pwc-sidebar-subsection:not([open]) > summary .pwc-sidebar-section-chevron { transform: none; }
    .pwc-sidebar-section-items { margin-block-start: 0.125rem; padding-inline-start: 1rem; }
    .pwc-sidebar-section .fi-sidebar-item-label { white-space: normal; }
    .pwc-sidebar-unavailable { opacity: 0.58; cursor: default; }
    .pwc-sidebar-section .pwc-sidebar-unavailable:hover { background: transparent; }
    #employee-photo, #contact-info, #current-employment, #employee-contracts { scroll-margin-top: 4.5rem; }

    html:not(.dark) .pwc-leave-lookup > .fi-section-header { background: #eaf7f8; }
    html:not(.dark) .pwc-leave-balances { background: #f7f5fc; }
    html:not(.dark) .pwc-leave-dates { background: #f5f4f3; }
    .pwc-leave-lookup > .fi-section-header,
    .pwc-leave-balances > .fi-section-header,
    .pwc-leave-dates > .fi-section-header { padding-block: 0.875rem; }

    /* ---------- School colors in the light theme ---------- */
    html:not(.dark) .fi-body { background: #f6f4f3; }
    html:not(.dark) .fi-sidebar {
        background: linear-gradient(180deg, var(--school-primary-50), color-mix(in srgb, var(--school-primary-100) 55%, white));
        border-right: 1px solid var(--school-primary-100);
    }
    html:not(.dark) .fi-sidebar-header { background: #fff; border-bottom: 3px solid var(--school-primary-700); }
    html:not(.dark) .fi-sidebar-group-label { color: var(--school-primary-700); opacity: 0.85; }
    html:not(.dark) .fi-sidebar-item-btn:hover { background: var(--school-primary-100); }
    html:not(.dark) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: var(--school-primary-200);
        box-shadow: inset 3px 0 0 var(--school-primary-700);
    }
    html:not(.dark) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
    html:not(.dark) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon { color: var(--school-primary-800); font-weight: 600; }
    html:not(.dark) .fi-sidebar-item-icon { color: color-mix(in srgb, var(--school-primary-700) 55%, #8a8583); }
    html:not(.dark) .fi-sidebar-nav-groups > .fi-sidebar-group + .fi-sidebar-group { border-top-color: var(--school-primary-100); }
    html:not(.dark) .fi-topbar { background: #fff; border-bottom: 1px solid #ece6e6; box-shadow: inset 0 -2px 0 var(--school-primary-100); }
    html:not(.dark) .fi-header-heading { color: var(--school-primary-900); }
    html:not(.dark) .fi-section,
    html:not(.dark) .fi-ta-ctn,
    html:not(.dark) .fi-wi-stats-overview-stat,
    html:not(.dark) .fi-wi-chart { border-color: var(--school-primary-100); }
    html:not(.dark) .fi-wi-stats-overview-stat { border-top: 3px solid var(--school-primary-200); }

    /* ---------- Dashboard welcome banner ---------- */
    .pwc-welcome {
        border-radius: 0.75rem;
        padding: 1.25rem 1.5rem;
        background: linear-gradient(120deg, var(--school-primary-900) 0%, var(--school-primary-700) 50%, var(--school-primary-600) 115%);
        border-bottom: 3px solid var(--school-accent);
        color: #fff;
        box-shadow: 0 1px 2px rgb(0 0 0 / 0.08);
    }
    .pwc-welcome__intro { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 0.75rem; }
    .pwc-welcome__date { font-size: 0.75rem; opacity: 0.8; text-transform: uppercase; letter-spacing: 0.05em; }
    .pwc-welcome__title { font-size: 1.375rem; font-weight: 700; margin-top: 0.125rem; }
    .pwc-welcome__school { font-size: 0.8125rem; opacity: 0.85; margin-top: 0.125rem; }
    .pwc-welcome__badges { display: flex; flex-wrap: wrap; gap: 0.375rem; }
    .pwc-welcome__badges .fi-badge { background: rgb(255 255 255 / 0.95); }
    .pwc-welcome__actions {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(9.5rem, 1fr));
        gap: 0.5rem;
        margin-top: 1rem;
    }
    .pwc-quick {
        display: flex; align-items: center; gap: 0.5rem;
        padding: 0.5rem 0.75rem;
        border-radius: 0.5rem;
        background: rgb(255 255 255 / 0.14);
        border: 1px solid rgb(255 255 255 / 0.22);
        font-size: 0.8125rem; font-weight: 600; color: #fff;
        transition: background 0.15s ease, transform 0.15s ease;
    }
    .pwc-quick:hover { background: rgb(255 255 255 / 0.26); transform: translateY(-1px); }
    .pwc-quick__icon { width: 1.125rem; height: 1.125rem; flex-shrink: 0; }

    /* ---------- Compact tables (every table in the system) ---------- */
    /* Cell content: 6px x 8px instead of 16px x 12px, and smaller text. */
    .fi-ta-table :is(.fi-ta-text, .fi-ta-icon, .fi-ta-checkbox, .fi-ta-color, .fi-ta-image, .fi-ta-select, .fi-ta-text-input, .fi-ta-toggle):not(.fi-inline),
    .fi-ta-table .fi-ta-cell .fi-ta-state-placeholder,
    .fi-ta-table .fi-ta-cell:has(.fi-ta-actions),
    .fi-ta-table .fi-ta-cell:has(.fi-ta-record-checkbox),
    .fi-ta-table .fi-ta-cell.fi-ta-selection-cell,
    .fi-ta-table .fi-ta-cell.fi-ta-summary-row-heading-cell {
        padding-block: 0.375rem;
        padding-inline: 0.5rem;
    }
    .fi-ta-table .fi-ta-header-cell { padding-block: 0.5rem; padding-inline: 0.5rem; font-size: 0.75rem; line-height: 1rem; }
    @media (min-width: 40rem) {
        .fi-ta-table .fi-ta-header-cell:first-of-type { padding-inline-start: 1rem; }
        .fi-ta-table .fi-ta-header-cell:last-of-type { padding-inline-end: 1rem; }
        .fi-ta-table .fi-ta-cell:first-child { padding-inline-start: 0.5rem; }
        .fi-ta-table .fi-ta-cell:last-child { padding-inline-end: 0.5rem; }
    }
    .fi-ta-table .fi-ta-text-item,
    .fi-ta-table .fi-ta-text-item-label,
    .fi-ta-table .fi-ta-cell { font-size: 0.8125rem; line-height: 1.15rem; }
    .fi-ta-table .fi-ta-text-description { font-size: 0.75rem; line-height: 1rem; }
    .pwc-supply-report .fi-ta-table { table-layout: fixed; min-width: 36rem; }
    .pwc-yearly-supply-report .fi-ta-table { min-width: 64rem; font-variant-numeric: tabular-nums; }
    .pwc-yearly-supply-report .fi-ta-table th:first-child { width: 18%; }
    .pwc-yearly-supply-report .fi-ta-table th:nth-child(2) { width: 6%; }
    .pwc-yearly-supply-report .fi-ta-table th:last-child { width: 9%; }
    .pwc-yearly-supply-report .fi-ta-table td:last-child { font-weight: 700; }
    .pwc-date-range-supply-report .fi-ta-table { table-layout: auto; font-variant-numeric: tabular-nums; }
    .pwc-date-range-supply-report .fi-ta-table th { min-width: 5.5rem; }
    .pwc-date-range-supply-report .fi-ta-table th:first-child { min-width: 12rem; }
    .pwc-date-range-supply-report .fi-ta-table th:nth-child(2) { min-width: 4rem; }
    .pwc-date-range-supply-report .fi-ta-table th:last-child { min-width: 7rem; }
    .pwc-date-range-supply-report .fi-ta-table td:last-child { font-weight: 700; }
    .pwc-supply-report-totals { width: 100%; max-width: 30rem; font-size: 0.75rem; }
    .pwc-supply-report-totals caption { padding-block-end: 0.375rem; text-align: left; font-weight: 700; }
    .pwc-supply-report-totals :is(th, td) { padding: 0.25rem 0.375rem; text-align: left; }
    .pwc-supply-report-totals thead { border-bottom: 1px solid color-mix(in srgb, currentColor 22%, transparent); }
    .pwc-supply-report-totals :is(th, td):last-child { text-align: right; font-variant-numeric: tabular-nums; }
    .pwc-supply-report .fi-ta-table :is(.fi-ta-header-cell, .fi-ta-text:not(.fi-inline)) {
        padding: 0.25rem 0.375rem;
        overflow-wrap: anywhere;
    }
    .pwc-supply-report .fi-ta-table .fi-ta-header-cell { font-size: 0.6875rem; line-height: 0.9375rem; }
    .pwc-supply-report .fi-ta-table :is(.fi-ta-text-item, .fi-ta-text-item-label) { font-size: 0.75rem; line-height: 1rem; }
    .fi-ta-table .fi-ta-icon .fi-icon { width: 1.125rem; height: 1.125rem; }
    .fi-ta-table .fi-badge { padding-block: 0.0625rem; padding-inline: 0.375rem; font-size: 0.6875rem; line-height: 1rem; min-height: 0; }
    .fi-ta-table .fi-ta-actions { gap: 0.5rem; }
    .fi-ta-table .fi-ta-actions .fi-link { font-size: 0.75rem; }
    .fi-ta-table .fi-ta-actions .fi-icon { width: 1rem; height: 1rem; }
    /* Group headers ("Year level: All year") and summaries (totals). */
    .fi-ta-table .fi-ta-group-header { padding-block: 0.375rem; padding-inline: 0.75rem; font-size: 0.75rem; }
    .fi-ta-table .fi-ta-group-header-cell,
    .fi-ta-table .fi-ta-summary-row .fi-ta-cell,
    .fi-ta-table .fi-ta-summary-header-cell { padding-block: 0.25rem; font-size: 0.75rem; }
    .fi-ta-table .fi-ta-summary-row .fi-ta-text:not(.fi-inline) { padding-block: 0.25rem; }
    /* Toolbar, filters and pagination around the table. */
    .fi-ta-header-toolbar { padding-block: 0.5rem; }
    .fi-ta-filters-above-content-ctn { padding: 0.75rem 1rem; }
    .fi-ta-ctn .fi-pagination { padding-block: 0.5rem; }
    .fi-ta-ctn .fi-pagination-overview, .fi-ta-ctn .fi-pagination-item-label { font-size: 0.75rem; }
    /* Light zebra striping so long rows are easy to follow. */
    html:not(.dark) .fi-ta-table > tbody > .fi-ta-row:nth-child(even) { background: color-mix(in srgb, var(--school-primary-50) 40%, white); }
    .dark .fi-ta-table > tbody > .fi-ta-row:nth-child(even) { background: rgb(255 255 255 / 0.02); }

    /* Tighter stat cards */
    .fi-wi-stats-overview-stat { padding: 1rem 1.125rem; }
    .fi-wi-stats-overview-stat-value { font-size: 1.625rem; }
</style>
