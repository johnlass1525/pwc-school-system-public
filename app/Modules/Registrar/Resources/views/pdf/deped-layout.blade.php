<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
{{-- DepEd school forms: plain black and white, DepEd's own header (no school letterhead). --}}
<style>
    @page { margin: 22px 26px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8px; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    .grid th, .grid td { border: 0.6px solid #000; padding: 2px 3px; vertical-align: middle; }
    .grid th { font-weight: bold; text-align: center; font-size: 7.5px; }
    .plain td { padding: 1px 3px; vertical-align: bottom; }
    .c { text-align: center; }
    .r { text-align: right; }
    .b { font-weight: bold; }
    .i { font-style: italic; }
    .u { border-bottom: 0.6px solid #000; }
    .sm { font-size: 7px; }
    .xs { font-size: 6.3px; }
    .lg { font-size: 11px; }
    .xl { font-size: 13px; }
    .indent { padding-left: 12px !important; }
    .shade { background: #e6e6e6; }
    .box { border: 0.8px solid #000; padding: 4px 6px; margin-bottom: 5px; }
    .bar { background: #d9d9d9; border: 0.8px solid #000; font-weight: bold; text-align: center; padding: 2px; margin: 4px 0 3px; font-size: 8.5px; }
    .page-break { page-break-after: always; }
    .panel { width: 50%; vertical-align: top; padding: 0 14px; }
    .line { border-top: 0.6px solid #000; display: inline-block; min-width: 170px; padding-top: 1px; text-align: center; }
    .check { display: inline-block; width: 8px; height: 8px; border: 0.7px solid #000; text-align: center; line-height: 8px; font-size: 7px; }
</style>
@stack('styles')
</head>
<body>
    @yield('content')
</body>
</html>
