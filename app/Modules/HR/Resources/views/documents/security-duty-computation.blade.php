@php($theme = app(\App\Support\SchoolTheme::class))
@php($hours = fn ($minutes) => $minutes === null ? '—' : number_format($minutes / 60, 2))
@php($money = fn ($amount) => $amount === null ? '—' : number_format((float) (string) $amount, 2))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font: 12px/1.4 system-ui,sans-serif; color:#252525; margin: 24px; }
        header { display:flex; gap:12px; align-items:center; }
        h1,h2,p { margin: 4px 0; }
        table { border-collapse:collapse; width:100%; margin: 12px 0; }
        th, td { border:1px solid #aaa; padding:.25rem; text-align:right; }
        th { background:#f1f1f1; }
        .text { text-align:left; }
        @page { size: {{ $orientation }}; margin: 9mm; }
        @media print {
            body { margin:0; font-size:8pt; }
            th,td { padding: .9mm; }
            button { display:none; }
            article + article { break-before:page; }
            tr { break-inside:avoid; }
        }
    </style>
</head>
<body>
<header><img src="{{ $theme->logoUrl() }}" width="36" height="36" alt=""><div>{{ $theme->name() }}<h1>{{ $title }}</h1></div></header>
<p>{{ $from->format('M j, Y') }} – {{ $through->format('M j, Y') }}</p>
<p>Attendance-based estimate. Only approved overtime is included in total pay.</p>
<button type="button" onclick="window.print()">Print report</button>
@if ($totalsOnly)
    <table>
        <thead>
            <tr><th rowspan="2" class="text">Guard</th><th colspan="3">Regular</th><th colspan="3">Graveyard</th><th colspan="4">Attendance</th><th colspan="3">Deductions</th><th rowspan="2">Total pay</th></tr>
            <tr><th>Days</th><th>Hours</th><th>Pay</th><th>Days</th><th>Hours</th><th>Pay</th><th>Days</th><th>Worked hrs</th><th>Approved OT hrs</th><th>OT pay</th><th>Late min</th><th>UT min</th><th>Deduction</th></tr>
        </thead>
        <tbody>
        @forelse ($cards as $card)
            @php($total = $card['totals'])
            <tr>
                <td class="text">{{ $card['person']->full_name }}</td>
                <td>{{ $total['regular_days'] }}</td><td>{{ $hours($total['regular_minutes']) }}</td><td>{{ $money($total['regular_pay']) }}</td>
                <td>{{ $total['graveyard_days'] }}</td><td>{{ $hours($total['graveyard_minutes']) }}</td><td>{{ $money($total['graveyard_pay']) }}</td>
                <td>{{ $total['days'] }}</td><td>{{ $hours($total['worked']) }}</td><td>{{ $hours($total['approved_ot']) }}</td><td>{{ $money($total['approved_pay']) }}</td>
                <td>{{ $total['late'] }}</td><td>{{ $total['undertime'] }}</td><td>{{ $money($total['deduction']) }}</td><td>{{ $money($total['total_pay']) }}</td>
            </tr>
        @empty
            <tr><td colspan="15" class="text">No personnel found.</td></tr>
        @endforelse
        </tbody>
        @if ($grandTotals !== [])
            <tfoot>
                <tr>
                    <th class="text">Grand total</th>
                    <th>{{ $grandTotals['regular_days'] }}</th><th>{{ $hours($grandTotals['regular_minutes']) }}</th><th>{{ $money($grandTotals['regular_pay']) }}</th>
                    <th>{{ $grandTotals['graveyard_days'] }}</th><th>{{ $hours($grandTotals['graveyard_minutes']) }}</th><th>{{ $money($grandTotals['graveyard_pay']) }}</th>
                    <th>{{ $grandTotals['days'] }}</th><th>{{ $hours($grandTotals['worked']) }}</th><th>{{ $hours($grandTotals['approved_ot']) }}</th><th>{{ $money($grandTotals['approved_pay']) }}</th>
                    <th>{{ $grandTotals['late'] }}</th><th>{{ $grandTotals['undertime'] }}</th><th>{{ $money($grandTotals['deduction']) }}</th><th>{{ $money($grandTotals['total_pay']) }}</th>
                </tr>
            </tfoot>
        @endif
    </table>
@else
    @forelse ($cards as $card)
        <article>
            <h2>{{ $card['person']->full_name }} · {{ $card['person']->personnel_no }}</h2>
            <table>
                <thead><tr><th class="text">Schedule</th><th class="text">Time In</th><th class="text">Time Out</th><th>Duty hrs</th><th>Late min</th><th>UT min</th><th>Deduction</th><th>Regular hrs</th><th>Computed OT hrs</th><th>Approved OT hrs</th><th>Monthly</th><th>Daily</th><th>Hourly</th><th>Regular pay</th></tr></thead>
                <tbody>
                @forelse ($card['computed'] as $row)
                    @isset($row['unclassified'])
                        <tr><td colspan="14" class="text">Unclassified legacy punch · {{ $row['unclassified'] }}</td></tr>
                    @else
                        <tr>
                            <td class="text">{{ $row['schedule'] ?? 'Unscheduled' }}</td>
                            <td class="text">{{ $row['in'] ?? 'Missing' }}</td><td class="text">{{ $row['out'] ?? 'Missing' }}</td>
                            <td>{{ $hours($row['minutes']) }}</td><td>{{ $row['late'] ?? '—' }}</td><td>{{ $row['undertime'] ?? '—' }}</td>
                            <td>{{ $money($row['deduction']) }}</td><td>{{ $hours($row['regular']) }}</td>
                            <td>{{ $hours($row['computed_ot']) }}</td><td>{{ $hours($row['approved_ot']) }}</td>
                            <td>{{ $money($row['monthly_rate']) }}</td><td>{{ $money($row['daily_rate']) }}</td><td>{{ $money($row['hourly_rate']) }}</td>
                            <td>{{ $money($row['regular_pay']) }}</td>
                        </tr>
                    @endisset
                @empty
                    <tr><td colspan="14" class="text">No attendance punches in this period.</td></tr>
                @endforelse
                </tbody>
            </table>
            <p>Approved OT pay {{ $money($card['totals']['approved_pay']) }} · Total pay {{ $money($card['totals']['total_pay']) }}</p>
        </article>
    @empty
        <p>No personnel found.</p>
    @endforelse
@endif
</body>
</html>
