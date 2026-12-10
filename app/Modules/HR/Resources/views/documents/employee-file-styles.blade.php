<style>
    .efile-preview { overflow-x: auto; padding: .25rem; }
    .efile-preview .efile {
        min-width: 34rem;
        max-width: 52rem;
        margin: 0 auto;
        padding: 1.25rem;
        border: 1px solid var(--gray-200, #d9dfe3);
        border-radius: .5rem;
        font-size: .875rem;
    }
    .dark .efile-preview .efile { border-color: var(--gray-700, #39424a); }
    .efile-heading { text-align: center; margin-bottom: 1.2em; }
    .efile-school, .efile-title, .efile-section-title { font-weight: bold; }
    .efile-title { margin: .9em 0 0; font-size: 1.2em; letter-spacing: .045em; text-transform: uppercase; }
    .efile .efile-photo { display: inline-block; border: 1px solid #969da1; }
    .efile table { width: 100%; border-collapse: collapse; }
    .efile-identity { margin: 0 auto 1em; }
    .efile-identity td { vertical-align: middle; }
    .efile-identity-text { width: 54%; text-align: right; padding-right: 1.2em; }
    .efile-identity-photo { width: 46%; }
    .efile-name { font-size: 1.15em; margin-bottom: .25em; font-weight: bold; }
    .efile-identity-dates { margin-top: .5em; }
    .efile-section-title { font-size: 1em; margin: .8em 0 .25em; text-transform: uppercase; page-break-after: avoid; }
    .efile-fields { table-layout: fixed; margin-bottom: .55em; }
    .efile-fields td { padding: .27em .45em; vertical-align: top; border-bottom: 1px solid #a1a6ab; }
    .efile-field-label { margin-right: .3em; font-weight: bold; }
    .efile-field-value, .efile-records td { white-space: pre-line; overflow-wrap: break-word; }
    .efile-records { table-layout: fixed; margin-bottom: .8em; }
    .efile-records th, .efile-records td { padding: .3em .42em; border: 1px solid #8d949a; vertical-align: top; text-align: left; }
    .efile-records th, .efile-record-title { background: #edf1f3; font-weight: bold; }
    .efile-records th { overflow-wrap: break-word; }
    .efile-record-title {
        margin: 0;
        padding: .3em .42em;
        border: 1px solid #8d949a;
        border-bottom: 0;
        font-size: 1em;
        text-transform: uppercase;
        page-break-after: avoid;
    }
    .efile-records tr { page-break-inside: avoid; }
    .efile .efile-paired { table-layout: fixed; margin-bottom: .2em; page-break-inside: avoid; }
    .efile-paired > tbody > tr > td { padding-right: .38em; vertical-align: top; }
    .efile-paired > tbody > tr > td + td { padding-right: 0; padding-left: .38em; }
    .efile-printed { margin-top: .3em; }
    .dark .efile-preview .efile-records th, .dark .efile-preview .efile-record-title { background: var(--gray-800, #263039); }
</style>
