<style>
    .fees-box { display: grid; gap: 1rem; }
    .fees-cols { display: grid; gap: 1rem; grid-template-columns: 1fr; }
    @media (min-width: 1024px) { .fees-cols { grid-template-columns: 3fr 2fr; } }
    .fees-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .fees-table th { text-align: left; font-weight: 600; font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: var(--gray-500); padding: .4rem .6rem; border-bottom: 1px solid var(--gray-200); }
    .fees-table td { padding: .4rem .6rem; border-bottom: 1px solid var(--gray-100); vertical-align: top; }
    .fees-table .r { text-align: right; white-space: nowrap; }
    .fees-table tr.group td { background: var(--gray-50); font-weight: 600; color: var(--primary-700); font-size: .8rem; }
    .fees-table tr.total td { font-weight: 700; border-top: 2px solid var(--gray-300); }
    .fees-table tr.muted td, .fees-muted { color: var(--gray-500); }
    .fees-table tr.cancelled td { color: var(--gray-400); text-decoration: line-through; }
    .fees-card { border: 1px solid var(--gray-200); border-radius: .75rem; padding: .75rem; background: white; }
    .dark .fees-card { background: transparent; border-color: rgba(255,255,255,.1); }
    .fees-card h4 { font-weight: 600; font-size: .9rem; margin-bottom: .5rem; }
    .fees-note { font-size: .8rem; padding: .5rem .75rem; border-radius: .5rem; background: var(--warning-50); color: var(--warning-700); }
    .fees-big { font-size: 1.5rem; font-weight: 700; color: var(--primary-700); }
    .fees-stats { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    @media (min-width: 768px) { .fees-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .fees-stat { border: 1px solid var(--gray-200); border-radius: .75rem; padding: .6rem .8rem; }
    .fees-stat .k { font-size: .75rem; color: var(--gray-500); }
    .fees-stat .v { font-size: 1.1rem; font-weight: 700; }
</style>
