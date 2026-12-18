@php($theme = app(\App\Support\SchoolTheme::class))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ $theme->name() }}</title>
    <style>
        body { max-width: 50rem; margin: 1rem auto; padding: 0 1rem; font: .875rem/1.4 system-ui, sans-serif; color: #242424; }
        header { display: flex; align-items: center; gap: .75rem; }
        header img { object-fit: contain; }
        h1, h2, p { margin: .25rem 0; }
        table { width: 100%; border-collapse: collapse; margin-top: .75rem; }
        th, td { text-align: left; border: 1px solid #bbb; padding: .3rem .45rem; }
        th { background: #f2f2f2; }
        td:last-child, th:last-child { text-align: right; }
        footer { margin-top: 1.75rem; display: flex; justify-content: space-between; gap: 1rem; }
        article + article { margin-top: 2rem; }
        @page { size: {{ $orientation ?? 'portrait' }}; margin: 11mm; }
        @media print {
            body { max-width: none; margin: 0; padding: 0; }
            button { display: none; }
            tr, footer { break-inside: avoid; }
            article + article { break-before: page; margin-top: 0; }
        }
    </style>
</head>
<body>
<button type="button" onclick="window.print()">{{ $attendance ? 'Print attendance' : 'Print DTR' }}</button>
@if ($attendance)
    <p>Personnel shown {{ $cards->count() }}</p>
@endif
@forelse ($cards as $card)
    <article>
        <header>
            <img src="{{ $theme->logoUrl() }}" alt="" width="48" height="48">
            <div><p>{{ $theme->name() }}</p><h1>{{ $title }}</h1></div>
        </header>
        <p>{{ $from->format('M j, Y') }} – {{ $through->format('M j, Y') }}</p>
        <h2>{{ $card['person']->full_name }}</h2>
        <p>Personnel ID {{ $card['person']->personnel_no }}</p>
        @if ($holidays->isNotEmpty())
            <p>Holidays</p>
            <ul>
                @foreach ($holidays as $holiday)
                    <li>{{ $holiday['start']->format('M j') }}@if (! $holiday['start']->isSameDay($holiday['end'])) – {{ $holiday['end']->format('M j') }}@endif · {{ $holiday['name'] }}</li>
                @endforeach
            </ul>
        @endif
        <table>
            <thead><tr><th>Time In</th><th>Time Out</th><th>Hours worked</th></tr></thead>
            <tbody>
                @forelse ($card['sessions'] as $session)
                    <tr>
                        @isset($session['unclassified'])
                            <td colspan="2">Unclassified legacy punch · {{ $session['unclassified'] }}</td>
                            <td>—</td>
                        @else
                            <td>{{ $session['in'] ?? 'Missing Time In' }}</td>
                            <td>{{ $session['out'] ?? ($attendance ? 'Pending' : 'Missing Time Out') }}</td>
                            <td>{{ $session['minutes'] === null ? '—' : ($attendance ? intdiv($session['minutes'], 60).'h '.($session['minutes'] % 60).'m' : number_format($session['minutes'] / 60, 2)) }}</td>
                        @endisset
                    </tr>
                @empty
                    <tr><td colspan="3">No attendance punches in this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><th colspan="2">Total hours</th><td>{{ number_format($card['totalMinutes'] / 60, 2) }}</td></tr></tfoot>
        </table>
        <footer><span>Personnel signature ____________________</span><span>Approved by {{ $approvedBy ?: '____________________' }}</span></footer>
    </article>
@empty
    <h1>{{ $title }}</h1>
    <p>No personnel found for this designation.</p>
@endforelse
</body>
</html>
