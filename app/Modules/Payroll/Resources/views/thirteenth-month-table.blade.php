@php
    $m = fn ($v) => $v === null ? '-' : number_format((float) $v, 2);
    $halves = \App\Modules\Payroll\Models\PayrollRun::THIRTEENTH_MONTH_HALVES;
    $hasPayroll = \App\Modules\Payroll\Services\ThirteenthMonthReportService::hasPayroll($report);
    $monthNames = collect(range(1, 12))->mapWithKeys(fn (int $n) => [$n => \Illuminate\Support\Carbon::create(2000, $n, 1)->format('M')]);
    $columns = 2 + 12 + 1 + 2 + ($hasPayroll ? 4 : 0);
    $halfLabel = fn (array $half) => $monthNames[$half['from']].'-'.$monthNames[$half['to']];
@endphp
<table class="grid fees-table thirteenth-table">
    <thead>
        <tr><th rowspan="2">#</th><th rowspan="2">Employee</th><th colspan="12" class="c">Basic earned</th><th rowspan="2" class="r">Total</th>
            <th colspan="2" class="c">Accrued</th>@if ($hasPayroll)<th colspan="2" class="c">13th month pay</th><th rowspan="2" class="r">Tax</th><th rowspan="2" class="r">Net</th>@endif</tr>
        <tr>@foreach ($monthNames as $name)<th class="r">{{ $name }}</th>@endforeach
            @foreach ($halves as $half)<th class="r">{{ $halfLabel($half) }}</th>@endforeach
            @if ($hasPayroll)@foreach ($halves as $half)<th class="r">{{ $halfLabel($half) }}</th>@endforeach @endif</tr>
    </thead>
    <tbody>
        @forelse ($report['rows'] as $row)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $row['name'] }} <span class="muted">({{ $row['employee_no'] }})</span></td>
                @foreach ($monthNames as $n => $name)<td class="r">{{ $row['months'][$n] > 0 ? $m($row['months'][$n]) : '-' }}</td>@endforeach
                <td class="r">{{ $m($row['earned']) }}</td>
                @foreach ($halves as $half => $range)<td class="r">{{ $m($row['accrued'][$half]) }}</td>@endforeach
                @if ($hasPayroll)
                    @foreach ($halves as $half => $range)<td class="r">{{ $m($row['paid'][$half]) }}@if ($row['projected'][$half] > 0)<br><span class="muted">incl. {{ $m($row['projected'][$half]) }} proj.</span>@endif</td>@endforeach
                    <td class="r">{{ $m($row['tax']) }}</td><td class="r">{{ $m($row['net']) }}</td>
                @endif</tr>
        @empty
            <tr><td colspan="{{ $columns }}" class="c muted">No payroll in {{ $report['year'] }}.</td></tr>
        @endforelse
        <tr class="b total"><td></td><td>TOTAL ({{ $report['rows']->count() }})</td>
            @foreach ($monthNames as $n => $name)<td class="r">{{ $m($report['totals']['months'][$n]) }}</td>@endforeach
            <td class="r">{{ $m($report['totals']['earned']) }}</td>
            @foreach ($halves as $half => $range)<td class="r">{{ $m($report['totals']['accrued'][$half]) }}</td>@endforeach
            @if ($hasPayroll)
                @foreach ($halves as $half => $range)<td class="r">{{ $report['runs'][$half] ? $m($report['totals']['paid'][$half]) : '-' }}</td>@endforeach
                <td class="r">{{ $m($report['totals']['tax']) }}</td><td class="r">{{ $m($report['totals']['net']) }}</td>
            @endif</tr>
    </tbody>
</table>
<p class="muted">Basic earned: basic pay less late, undertime, absences and leave without pay, by month of the cut-off. Accrued: 13th month accrued, 1/12 of the
    basic earned in January to May (1st half) and June to December (2nd half).
    @if ($hasPayroll) 13th month pay: from each half's 13th month payroll, which also projects cut-offs with no payroll yet ("proj."; "-" until it is generated). @endif</p>
