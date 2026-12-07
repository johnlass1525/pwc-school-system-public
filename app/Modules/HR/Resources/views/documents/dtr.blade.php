@php($theme = app(\App\Support\SchoolTheme::class))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daily Time Record | {{ $employee->employee_no }} | {{ $theme->name() }}</title>
    <link rel="icon" href="{{ $theme->logoUrl() }}">
    <style>
        body { margin: 2rem auto; max-width: 62rem; padding: 0 1.25rem; font: 14px/1.5 system-ui, sans-serif; color: #171717; }
        header { display: flex; justify-content: space-between; flex-wrap: wrap; gap: .75rem; align-items: start; margin-bottom: 1.5rem; }
        h1, p { margin: 0 0 .35rem; }
        .branding { display: flex; align-items: center; gap: .5rem; margin-bottom: .35rem; }
        .branding img { object-fit: contain; }
        h1 { color: {{ $theme->shade(800, '#171717') }}; font-size: 1.6rem; }
        button { padding: .5rem 1rem; cursor: pointer; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d4d4d4; padding: .4rem .55rem; text-align: left; vertical-align: top; }
        thead, tfoot { font-weight: 600; background: {{ $theme->shade(100, '#f5f5f5') }}; }
        @media print {
            body { margin: 0; padding: 0; }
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
            <h1>Daily Time Record</h1>
            <p><strong>{{ $employee->full_name }}</strong> · {{ $employee->employee_no }}</p>
            <p>{{ $from->format('M j, Y') }} – {{ $through->format('M j, Y') }}</p>
        </div>
        <button type="button" onclick="window.print()">Print DTR</button>
    </header>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Time in</th>
                    <th scope="col">Time out</th>
                    <th scope="col">Late (min)</th>
                    <th scope="col">Undertime (min)</th>
                    <th scope="col">Exception</th>
                    @if ($showRemarks)
                        <th scope="col">Remarks</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td>{{ $log->work_date->format('D, M j, Y') }}</td>
                        <td>{{ $log->time_in ? \Illuminate\Support\Carbon::parse($log->time_in)->format($clockFormat) : '—' }}</td>
                        <td>{{ $log->time_out ? \Illuminate\Support\Carbon::parse($log->time_out)->format($clockFormat) : '—' }}</td>
                        <td>{{ $log->minutes_late }}</td>
                        <td>{{ $log->minutes_undertime }}</td>
                        <td>{{ match ($log->exception_status) { 'awol' => 'AWOL', 'adjusted' => 'Reclassified AWOL', default => '—' } }}</td>
                        @if ($showRemarks)
                            <td>{{ $log->remarks }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $showRemarks ? 7 : 6 }}">No attendance entries for this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="3" scope="row">Total</th>
                    <td>{{ $logs->sum('minutes_late') }}</td>
                    <td>{{ $logs->sum('minutes_undertime') }}</td>
                    <td colspan="{{ $showRemarks ? 2 : 1 }}"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</body>
</html>
