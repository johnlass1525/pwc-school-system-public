{{-- Shared look of the books pages: bordered tables, right-aligned amounts, totals, and a clean print. --}}
<style>
    .bk-table { width: 100%; border-collapse: collapse; font-size: .82rem; }
    .bk-table th { text-align: left; font-size: .72rem; font-weight: 700; text-transform: uppercase; padding: .35rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .7); }
    .bk-table td { padding: .32rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3); vertical-align: top; }
    .bk-r { text-align: right !important; white-space: nowrap; }
    .bk-total td { font-weight: 700; border-top: 1px solid rgb(156 163 175 / .8); border-bottom: 3px double rgb(156 163 175 / .8); }
    .bk-sub td { font-weight: 600; }
    .bk-head td { font-weight: 700; text-transform: uppercase; font-size: .75rem; padding-top: .8rem; border-bottom: none; }
    .bk-indent { padding-left: 1.5rem !important; }
    .bk-muted { opacity: .65; font-size: .75rem; }
    .bk-title { text-align: center; margin-bottom: .75rem; }
    .bk-title b { display: block; font-size: 1rem; }
    .bk-warn { color: rgb(220 38 38); font-weight: 700; }
    .bk-ok { color: rgb(22 163 74); font-weight: 700; }
    @media print {
        .fi-sidebar, .fi-topbar, .fi-header-actions, .fi-sc-form, .fi-fo-field, .bk-noprint { display: none !important; }
        .fi-main { padding: 0 !important; }
    }
</style>
