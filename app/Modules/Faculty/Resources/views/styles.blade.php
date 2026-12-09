<style>
    .faculty-attendance-roster { overflow-x: auto; border: 1px solid var(--gray-200); border-radius: .625rem; }
    .faculty-attendance-roster thead { background: var(--school-primary-50); }
    .faculty-attendance-roster :is(th, td) { padding: .5rem .75rem; }
    .faculty-attendance-roster tbody th { text-align: start; font-size: .875rem; font-weight: 500; overflow-wrap: anywhere; }
    .faculty-attendance-roster .faculty-attendance-status { width: clamp(8rem, 35%, 16rem); }
    .dark .faculty-attendance-roster { border-color: var(--gray-700); }
    .dark .faculty-attendance-roster thead { background: var(--gray-800); }

    .faculty-grade-filters > .fi-section-header,
    .faculty-grade-roster .fi-ta-header { padding-block: .75rem; }

    .faculty-grade-class {
        overflow: hidden;
        border: 1px solid var(--gray-200);
        border-radius: .75rem;
        background: white;
        font-size: .875rem;
    }
    .faculty-grade-summary { display: grid; gap: .75rem 1.5rem; padding: .875rem 1rem; }
    .faculty-grade-summary dt, .faculty-grade-meta { font-size: .75rem; color: var(--gray-600); }
    .faculty-grade-summary dd:not(.faculty-grade-meta) { font-weight: 650; }
    .faculty-grade-schedule { display: grid; border-top: 1px solid var(--gray-200); text-align: center; }
    .faculty-grade-schedule dt, .faculty-grade-roster .fi-ta-header {
        background: var(--school-primary-50);
        color: var(--school-primary-900);
    }
    .faculty-grade-schedule dt { padding: .35rem .75rem; font-size: .75rem; font-weight: 650; }
    .faculty-grade-schedule dd { padding: .4rem .75rem; }
    .faculty-grade-roster .fi-ta-header-cell { white-space: nowrap; }
    .faculty-grade-roster .fi-ta-cell { border-inline-end: 1px solid var(--gray-200); }
    .faculty-grade-roster .fi-ta-cell:last-child { border-inline-end: 0; }

    @media (min-width: 640px) {
        .faculty-grade-summary { grid-template-columns: 1fr 1fr; }
        .faculty-grade-schedule { grid-template-columns: 1fr 1fr 1.5fr; }
        .faculty-grade-schedule > div + div { border-inline-start: 1px solid var(--gray-200); }
    }

    .dark .faculty-grade-class { background: var(--gray-900); }
    .dark .faculty-grade-class, .dark .faculty-grade-schedule,
    .dark .faculty-grade-schedule > div + div, .dark .faculty-grade-roster .fi-ta-cell { border-color: var(--gray-700); }
    .dark .faculty-grade-summary dt, .dark .faculty-grade-meta { color: var(--gray-400); }
    .dark .faculty-grade-schedule dt, .dark .faculty-grade-roster .fi-ta-header { background: var(--gray-800); color: var(--gray-100); }

    @media print {
        .fi-sidebar, .fi-topbar, .fi-header-actions-ctn, .faculty-selection { display: none !important; }
        .fi-main { max-width: none !important; }
        .fi-body, .fi-section { background: white !important; color: black !important; }
        .fi-section { break-inside: avoid; }
    }
</style>
