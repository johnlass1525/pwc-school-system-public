@php
    $layout = app(\App\Modules\Payroll\Services\PayslipLayout::class);
    $pages = $layout->pages($lines, $run);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Payslips - {{ $school['system_name'] ?? config('app.name') }}</title>
<style>
    @page { margin: 0.4in; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 8pt; color: #111; margin: 0; }
    table { border-collapse: collapse; }
    table.row { width: 100%; table-layout: fixed; }
    table.row > tbody > tr > td.cell { width: 50%; vertical-align: top; padding: 7px 9px 6px; border: 1px dashed #444; }
    table.row > tbody > tr > td.cell.empty { border: none; }
    table.row.short > tbody > tr > td.cell { height: 4.6in; }
    .school { font-weight: bold; }
    .name { margin: 7px 0 5px; }
    table.items { width: 100%; }
    table.items td { border-bottom: 1px solid #d4d4d4; padding: 0.5px 4px; }
    table.items td.amount { width: 32%; text-align: right; border-left: 1px solid #d4d4d4; }
    table.items td.item { padding-left: 22px; }
    table.items td.head { font-weight: bold; padding-left: 0; border-bottom: none; }
    table.items tr.b td { font-weight: bold; }
    table.items tr.gap td { border: none; height: 4px; padding: 0; }
    .cut { border-top: 1.5px dashed #444; margin: 8px 0 6px; }
    table.stub td.sign { height: 16px; vertical-align: bottom; }
    .page-break { page-break-after: always; }
</style>
</head>
<body>
@foreach ($pages as $page)
    @foreach ($page as $row)
        <table class="row {{ $row['short'] ? 'short' : '' }}"{!! $loop->first ? '' : ' style="margin-top: 0.12in;"' !!}>
            <tr>
                @foreach ($row['lines'] as $line)
                    <td class="cell">@include('payroll::pdf.payslip-body', ['line' => $line, 'run' => $run, 'items' => $layout->items($line, $run)])</td>
                @endforeach
                @if (count($row['lines']) === 1)
                    <td class="cell empty"></td>
                @endif
            </tr>
        </table>
    @endforeach
    @if (! $loop->last)<div class="page-break"></div>@endif
@endforeach
</body>
</html>
