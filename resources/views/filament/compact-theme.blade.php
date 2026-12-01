{{-- Compact sidebar + dashboard styles (injected at HEAD_END by AdminPanelProvider; no build step needed). --}}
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
    .fi-sidebar-item-btn { padding: 0.3125rem 0.5rem; column-gap: 0.625rem; border-radius: 0.375rem; }
    .fi-sidebar-item-label { font-size: 0.8125rem; line-height: 1.15rem; }
    .fi-sidebar-item-icon { width: 1.05rem; height: 1.05rem; }
    .fi-sidebar-header { height: 3.25rem; }
    .fi-topbar { min-height: 3.25rem; }
    /* Thin divider between groups so sections read clearly */
    .fi-sidebar-nav-groups > .fi-sidebar-group + .fi-sidebar-group {
        border-top: 1px solid rgb(229 231 235 / 0.8);
        padding-top: 0.5rem;
    }
    .dark .fi-sidebar-nav-groups > .fi-sidebar-group + .fi-sidebar-group { border-top-color: rgb(255 255 255 / 0.08); }

    /* ---------- Light maroon & gray theme (light mode only; dark mode keeps Filament's dark look) ---------- */
    html:not(.dark) .fi-body { background: #f6f4f3; }
    html:not(.dark) .fi-sidebar {
        background: linear-gradient(180deg, #fbf3f5 0%, #f8f1f2 100%);
        border-right: 1px solid #f1dde2;
    }
    html:not(.dark) .fi-sidebar-header { background: #fff; border-bottom: 3px solid #842138; }
    html:not(.dark) .fi-sidebar-group-label { color: #842138; opacity: 0.85; }
    html:not(.dark) .fi-sidebar-item-btn:hover { background: #f5e3e7; }
    html:not(.dark) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: #ecc9d1;
        box-shadow: inset 3px 0 0 #842138;
    }
    html:not(.dark) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
    html:not(.dark) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon { color: #6e1d30; font-weight: 600; }
    html:not(.dark) .fi-sidebar-item-icon { color: #9a7f86; }
    html:not(.dark) .fi-sidebar-nav-groups > .fi-sidebar-group + .fi-sidebar-group { border-top-color: #efdde1; }
    html:not(.dark) .fi-topbar { background: #fff; border-bottom: 1px solid #ece6e6; box-shadow: inset 0 -2px 0 #f3e3e7; }
    html:not(.dark) .fi-header-heading { color: #4a1522; }
    html:not(.dark) .fi-section,
    html:not(.dark) .fi-ta-ctn,
    html:not(.dark) .fi-wi-stats-overview-stat,
    html:not(.dark) .fi-wi-chart { border-color: #ede4e5; }
    html:not(.dark) .fi-wi-stats-overview-stat { border-top: 3px solid #e8c4cc; }

    /* ---------- Dashboard welcome banner ---------- */
    .pwc-welcome {
        border-radius: 0.75rem;
        padding: 1.25rem 1.5rem;
        background: linear-gradient(120deg, #5c1a2a 0%, #842138 50%, #b45468 115%);
        border-bottom: 3px solid #c9a227;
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

    /* Tighter stat cards */
    .fi-wi-stats-overview-stat { padding: 1rem 1.125rem; }
    .fi-wi-stats-overview-stat-value { font-size: 1.625rem; }
</style>
