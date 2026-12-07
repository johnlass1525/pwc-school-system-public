@php($theme = app(\App\Support\SchoolTheme::class))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report->label() }} | {{ $theme->name() }}</title>
    <link rel="icon" href="{{ $theme->logoUrl() }}">
    <style>
        body { margin: 2rem auto; max-width: 80rem; padding: 0 1.25rem; font: 14px/1.45 system-ui, sans-serif; color: #292329; }
        header { display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
        h1, p { margin: 0 0 .35rem; }
        .branding { display: flex; align-items: center; gap: .5rem; margin-bottom: .35rem; }
        .branding img { object-fit: contain; }
        h1 { color: {{ $theme->shade(800, '#711c32') }}; font-size: 1.65rem; }
        dl { margin: .6rem 0 0; display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; }
        dl div { display: flex; gap: .4rem; }
        dt { font-weight: 600; }
        dd { margin: 0; }
        button { align-self: flex-start; padding: .6rem 1rem; border: 0; border-radius: .3rem; background: {{ $theme->shade(800, '#711c32') }}; color: #fff; cursor: pointer; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; vertical-align: top; border: 1px solid #d5cdd1; padding: .45rem .55rem; overflow-wrap: anywhere; }
        thead { background: {{ $theme->shade(100, '#f7eaf0') }}; }
        tbody tr:nth-child(even) { background: #faf8f9; }
        @page { size: landscape; }
        @media print {
            body { margin: 0; padding: 0; font-size: 10pt; }
            button { display: none; }
            tr { break-inside: avoid; }
            .table-container { overflow: visible; }
        }
    </style>
</head>
<body>
    <header>
        <div>
            <div class="branding"><img src="{{ $theme->logoUrl() }}" alt="" width="32" height="32"> {{ $theme->name() }}</div>
            <h1>{{ $report->label() }}</h1>
            <p>Generated {{ now()->format('M j, Y') }}</p>
            @if ($filterLabels)
                <dl>
                    @foreach ($filterLabels as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </div>
        <button type="button" onclick="window.print()">Print report</button>
    </header>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    @foreach ($columns as $label)
                        <th scope="col">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach ($columns as $field => $label)
                            <td>{{ $row[$field] ?? '—' }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}">No matching records.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</body>
</html>
