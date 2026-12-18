@php($theme = app(\App\Support\SchoolTheme::class))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Approved Overtime</title>
    <style>
        body { font: 12px/1.4 system-ui,sans-serif; margin:20px; }
        header { display:flex; gap:12px; align-items:center; }
        h1,p { margin:4px 0; }
        table { border-collapse:collapse; width:100%; margin-top:12px; }
        th,td { border:1px solid #aaa; padding:4px; text-align:left; }
        th { background:#f1f1f1; }
        @page { size: landscape; margin: 9mm; }
        @media print { body { margin:0; font-size:8pt; } button { display:none; } tr { break-inside:avoid; } }
    </style>
</head>
<body>
<header><img src="{{ $theme->logoUrl() }}" width="36" height="36" alt=""><div>{{ $theme->name() }}<h1>Approved Guard Overtime</h1></div></header>
<p>{{ $from->format('M j, Y') }} – {{ $through->format('M j, Y') }}</p>
<button type="button" onclick="window.print()">Print approved overtime</button>
<table>
    <thead><tr><th>Guard</th><th>Shift date</th><th>Time In</th><th>Time Out</th><th>Regular hrs</th><th>OT hrs</th><th>OT pay</th><th>Approved by</th><th>Approved at</th><th>Remarks</th></tr></thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
            <td>{{ $row->person->full_name }}</td><td>{{ $row->time_in->format('M j, Y') }}</td>
            <td>{{ $row->time_in->format('M j, g:i A') }}</td><td>{{ $row->time_out->format('M j, g:i A') }}</td>
            <td>{{ number_format($row->regular_minutes / 60, 2) }}</td><td>{{ number_format($row->overtime_minutes / 60, 2) }}</td>
            <td>{{ number_format((float) $row->amount, 2) }}</td><td>{{ $row->approver?->name ?? $row->legacy_approver ?? '—' }}</td>
            <td>{{ $row->approved_at?->format('M j, Y g:i A') ?? '—' }}</td><td>{{ $row->remarks ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="10">No approved overtime in this period.</td></tr>
    @endforelse
    </tbody>
</table>
</body>
</html>
