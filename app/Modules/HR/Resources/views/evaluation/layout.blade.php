@php($theme = app(\App\Support\SchoolTheme::class))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $theme->name() }}</title>
    <link rel="icon" href="{{ $theme->logoUrl() }}">
    @include('filament.branding-colors')
    <style>
        :root { color-scheme: light; --evaluation-primary: var(--school-primary-800); --text: #27313b; --muted: #555d65; --line: #ded9d5; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f7f5f3; color: var(--text); font: 1rem/1.5 system-ui, sans-serif; }
        .evaluation-report { background: linear-gradient(145deg, var(--school-primary-100), var(--school-primary-50) 65%, #f7f5f3); }
        a { color: var(--evaluation-primary); }
        h1, h2, h3, p { margin: 0 0 .75rem; }
        h1 { color: var(--evaluation-primary); font-size: clamp(1.5rem, 5vw, 2.1rem); line-height: 1.18; }
        h2 { font-size: 1.13rem; }
        h3 { font-size: 1rem; }
        .masthead { color: white; background: var(--evaluation-primary); border-bottom: 3px solid var(--school-accent); }
        .masthead-inner { display: flex; align-items: center; gap: .7rem; max-width: 64rem; margin: auto; padding: .65rem 1rem; }
        .masthead img { width: 2.5rem; height: 2.5rem; object-fit: contain; }
        .masthead .navigation { margin-left: auto; }
        main { max-width: 64rem; margin: 2rem auto; padding: 0 1rem; }
        .panel { padding: clamp(1rem, 4vw, 1.5rem); background: white; border: 1px solid var(--line); border-radius: .65rem; margin-bottom: 1rem; }
        .compact { max-width: 30rem; margin: 3rem auto; }
        .muted { color: var(--muted); }
        .label { display: block; margin-bottom: .3rem; font-weight: 600; }
        input[type=text], textarea { width: 100%; padding: .65rem .75rem; font: inherit; color: inherit; border: 1px solid #a09a95; border-radius: .35rem; }
        textarea { resize: vertical; }
        button, .button { display: inline-block; padding: .6rem 1rem; border-radius: .35rem; border: 1px solid transparent; background: var(--evaluation-primary); color: white; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .quiet { background: transparent; border-color: currentColor; color: inherit; }
        .login-button { width: 100%; margin: 1rem 0; }
        :focus-visible { outline: 3px solid #126395; outline-offset: 3px; }
        .status, .error { padding: .65rem .8rem; border-radius: .35rem; }
        .status { background: #eaf5ea; color: #244f30; }
        .error { background: #fbecef; color: #85203b; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: 1rem; }
        .cards .panel { margin: 0; }
        .class-meta { color: var(--muted); }
        .rating-guide { display: flex; flex-wrap: wrap; list-style: none; gap: .35rem 1rem; margin: 0; padding: 0; }
        .rating-guide strong { color: var(--evaluation-primary); }
        .questions { list-style: none; margin: 0; padding: 0; }
        .question { padding: 1rem 0; border-top: 1px solid var(--line); }
        .question:last-child { padding-bottom: 0; }
        fieldset { min-width: 0; margin: 0; padding: 0; border: 0; }
        legend { padding: 0; margin-bottom: .55rem; font-weight: 600; }
        .options { display: grid; grid-template-columns: repeat(5, minmax(0, 3rem)); gap: .35rem; }
        .options label { display: flex; align-items: center; justify-content: center; gap: .2rem; min-height: 2.65rem; border: 1px solid var(--line); border-radius: .35rem; cursor: pointer; }
        .options label:has(input:checked) { border-color: var(--evaluation-primary); background: var(--school-primary-50); }
        .options input { margin: 0; accent-color: var(--evaluation-primary); }
        .score { display: flex; justify-content: space-between; align-items: baseline; gap: .75rem; }
        .score strong { flex-shrink: 0; }
        .comment { white-space: pre-wrap; overflow-wrap: anywhere; }
        .report-heading { background: var(--school-primary-700); color: white; margin: 0; padding: .75rem 1rem; }
        .report-group { padding: 0; overflow: clip; }
        .report-group .questions { padding: 0 1rem 1rem; }
        .report-group .question:first-child { border-top: 0; }
        .visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        @media print {
            body, .evaluation-report { background: white; font-size: 10pt; }
            .masthead { color: black; background: white; border: 0; }
            .report-heading { background: white; color: black; border-bottom: 1px solid var(--line); }
            main { margin: 0 auto; }
            .navigation, .no-print { display: none; }
            .question { break-inside: avoid; }
        }
    </style>
</head>
<body class="@yield('body-class')">
    <header class="masthead">
        <div class="masthead-inner">
            <img src="{{ $theme->logoUrl() }}" alt="">
            <strong>{{ $theme->name() }}</strong>
            @hasSection('navigation')
                <div class="navigation">@yield('navigation')</div>
            @endif
        </div>
    </header>
    <main>
        @yield('content')
    </main>
</body>
</html>
