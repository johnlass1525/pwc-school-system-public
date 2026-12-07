<!doctype html>
@php($theme = app(\App\Support\SchoolTheme::class))
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Student Portal</title>
    @include('filament.branding-colors')
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #252424; background: #f6f5f4; }
        * { box-sizing: border-box; }
        body { margin: 0; }
        a { color: var(--school-primary-800); }
        a:focus-visible, button:focus-visible, select:focus-visible, input:focus-visible, summary:focus-visible { outline: 3px solid var(--school-primary-500); outline-offset: 2px; }
        .portal-header { background: #fff; border-bottom: 3px solid var(--school-accent); }
        .portal-bar { max-width: 86rem; margin: 0 auto; padding: .85rem 1.5rem; display: flex; align-items: center; gap: 1rem; justify-content: space-between; }
        .portal-brand { display: flex; align-items: center; gap: .65rem; }
        .portal-brand img { width: 2.6rem; height: 2.6rem; object-fit: contain; }
        .portal-brand strong, .portal-brand span { display: block; }
        .portal-brand span { color: #6b6666; font-size: .85rem; }
        .portal-layout { display: grid; grid-template-columns: 15rem minmax(0, 1fr); align-items: start; gap: 1.5rem; max-width: 86rem; margin: 0 auto; padding: 1.5rem; }
        .portal-nav { background: #fff; border: 1px solid var(--school-primary-100); border-radius: .75rem; overflow: hidden; }
        .portal-nav > a, .portal-nav summary { display: flex; align-items: center; justify-content: space-between; background: var(--school-primary-800); color: #fff; font-weight: 650; }
        .portal-nav > a, .portal-nav summary, .portal-nav details a { padding: .75rem .95rem; }
        .portal-nav summary { cursor: pointer; list-style: none; }
        .portal-nav summary::-webkit-details-marker { display: none; }
        .portal-nav summary::after { content: ''; width: .45rem; height: .45rem; border-right: 2px solid; border-bottom: 2px solid; transform: rotate(45deg); }
        .portal-nav details[open] summary::after { transform: rotate(225deg); }
        .portal-nav details a { display: block; background: var(--school-primary-50); border-bottom: 1px solid var(--school-primary-100); color: #302527; font-size: .9rem; }
        .portal-nav a { text-decoration: none; }
        .portal-nav a:hover, .portal-nav a[aria-current="page"] { background: var(--school-primary-200); color: var(--school-primary-900); }
        .portal-nav a[aria-current="page"] { font-weight: 700; box-shadow: inset 3px 0 var(--school-primary-700); }
        .portal-card { padding: 1.25rem; background: #fff; border: 1px solid #e7e1e1; border-radius: .75rem; min-width: 0; }
        h1 { margin: 0 0 .85rem; color: var(--school-primary-900); font-size: clamp(1.45rem, 3vw, 2rem); }
        h2 { margin: 1.3rem 0 .7rem; font-size: 1.1rem; }
        p { line-height: 1.55; }
        .portal-meta { color: #696365; font-size: .875rem; }
        .portal-fields { display: flex; align-items: end; flex-wrap: wrap; gap: .65rem; margin-bottom: 1rem; }
        label { display: block; margin-bottom: .3rem; font-weight: 600; font-size: .88rem; }
        input, select, button { font: inherit; border-radius: .4rem; padding: .55rem .65rem; }
        input, select { border: 1px solid #bdb5b5; background: #fff; color: #242122; min-width: 0; max-width: 100%; }
        button { cursor: pointer; border: 1px solid var(--school-primary-800); background: var(--school-primary-800); color: #fff; }
        .portal-bar button { background: #fff; color: var(--school-primary-800); }
        .portal-table { overflow-x: auto; border: 1px solid #e9e2e2; border-radius: .4rem; }
        table { width: 100%; border-collapse: collapse; font-size: .88rem; text-align: left; }
        th, td { padding: .62rem .65rem; border-bottom: 1px solid #e9e2e2; vertical-align: top; }
        th { color: var(--school-primary-900); background: var(--school-primary-50); font-weight: 650; }
        tbody tr:last-child td { border-bottom: 0; }
        td.money { white-space: nowrap; font-variant-numeric: tabular-nums; }
        .portal-facts { display: flex; flex-wrap: wrap; gap: .8rem 1.5rem; margin: 1rem 0 1.25rem; }
        .portal-facts dt { color: #696365; font-size: .8rem; }
        .portal-facts dd { margin: .2rem 0 0; font-weight: 650; }
        .portal-pagination { display: flex; gap: 1rem; align-items: center; margin-top: 1rem; font-size: .875rem; }
        .portal-login { width: min(28rem, calc(100% - 2rem)); margin: 3rem auto; }
        .portal-login form { display: grid; gap: 1rem; }
        .portal-login input { width: 100%; }
        .portal-error { padding: .7rem; border-left: 3px solid #a42943; background: #fff0f3; color: #75283c; }
        .portal-note { white-space: pre-wrap; }
        @media (max-width: 720px) {
            .portal-layout { grid-template-columns: minmax(0, 1fr); gap: .9rem; padding: .85rem; }
            .portal-bar { padding-inline: .85rem; }
            .portal-card { padding: .85rem; }
        }
    </style>
</head>
<body>
    <header class="portal-header">
        <div class="portal-bar">
            <div class="portal-brand">
                @if ($theme->logoPath()) <img src="{{ $theme->logoUrl() }}" alt=""> @endif
                <div><strong>Student Portal</strong><span>{{ $theme->name() }}</span></div>
            </div>
            @yield('account')
        </div>
    </header>
    @yield('content')
</body>
</html>
