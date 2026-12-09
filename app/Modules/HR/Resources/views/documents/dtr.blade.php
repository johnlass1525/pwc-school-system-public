@php($theme = app(\App\Support\SchoolTheme::class))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $filters['monthly'] ? 'Monthly Daily Time Record' : 'Daily Time Record' }} @isset($employee)| {{ $employee->employee_no }} @endisset| {{ $theme->name() }}</title>
    <link rel="icon" href="{{ $theme->logoUrl() }}">
    <style>
        body { margin: 1.5rem auto; padding: 0 1rem; max-width: 82rem; }
        .edtr-dtr-report :is(h2, h3, p) { margin: 0; }
        .edtr-dtr-report button { padding: .5rem .8rem; cursor: pointer; }
        .edtr-dtr-report button svg { display: none; }
    </style>
</head>
<body class="dtr-print-document">
    @include('hr::documents.dtr-results', ['standalone' => true])
    @if (($autoPrint ?? false) && $reports->isNotEmpty())
        <script>
            window.addEventListener('load', () => window.print(), { once: true });
        </script>
    @endif
</body>
</html>
