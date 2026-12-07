@php($theme = app(\App\Support\SchoolTheme::class))
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>@yield('title') - {{ $school['system_name'] ?? $theme->name() }}</title>
<style>
    @page { margin: 36px 40px 48px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #111; }
    .header { text-align: center; border-bottom: 2px solid {{ $theme->shade(800, '#1e3a8a') }}; padding-bottom: 8px; margin-bottom: 14px; }
    .header img { height: 58px; float: left; }
    .school { font-size: 16px; font-weight: bold; color: {{ $theme->shade(800, '#1e3a8a') }}; letter-spacing: .5px; }
    .sub { font-size: 9.5px; color: #444; }
    .doc-title { text-align: center; font-size: 14px; font-weight: bold; text-transform: uppercase; margin: 10px 0 12px; letter-spacing: 1px; }
    table { width: 100%; border-collapse: collapse; }
    table.grid th, table.grid td { border: 1px solid #777; padding: 4px 5px; }
    table.grid th { background: {{ $theme->shade(100, '#e8edf7') }}; font-size: 9.5px; }
    table.info td { padding: 2px 4px; vertical-align: top; }
    .label { color: #555; font-size: 9px; text-transform: uppercase; }
    .c { text-align: center; }
    .r { text-align: right; }
    .b { font-weight: bold; }
    .muted { color: #666; }
    .page-break { page-break-after: always; }
    .sign { margin-top: 40px; width: 100%; }
    .sign td { width: 50%; text-align: center; vertical-align: bottom; padding-top: 30px; }
    .sign .line { border-top: 1px solid #111; display: inline-block; min-width: 210px; padding-top: 3px; }
    .footer { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 8.5px; color: #666; }
    .cert-body { font-size: 12.5px; line-height: 1.9; text-align: justify; margin: 24px 20px; }
    .seal-note { font-size: 9px; color: #666; margin-top: 30px; }
</style>
@stack('styles')
</head>
<body>
    @yield('content')
</body>
</html>
