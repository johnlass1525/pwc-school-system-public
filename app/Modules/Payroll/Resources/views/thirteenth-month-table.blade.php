@php
    $m = fn ($v) => $v === null ? '-' : number_format((float) $v, 2);
    $hasRun = $report['run'] !== null;
    $monthNames = collect(range(1, 12))->mapWithKeys(fn (int $n) => [$n => \Illuminate\Support\Carbon::create(2000, $n, 1)->format('M')]);
@endphp
<table class="grid fees-table">
    <thead><tr><th>#</th><th>Employee</th>@foreach ($monthNames as $name)<th class="r">{{ $name }}</th>@endforeach
        <th class="r">Basic earned</th><th class="r">13th month accrued</th>
        @if ($hasRun)<th class="r">13th month pay</th><th class="r">Tax</th><th class="r">Net</th>@endif</tr></thead>
    <tbody>
        @forelse ($report['rows'] as $row)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $row['name'] }} <span class="muted">({{ $row['employee_no'] }})</span></td>
                @foreach ($monthNames as $n => $name)<td class="r">{{ $row['months'][$n] > 0 ? $m($row['months'][$n]) : '-' }}</td>@endforeach
                <td class="r">{{ $m($row['earned']) }}</td><td class="r">{{ $m($row['accrued']) }}</td>
                @if ($hasRun)<td class="r">{{ $m($row['thirteenth']) }}@if (($row['projected'] ?? 0) > 0)<br><span class="muted">incl. {{ $m($row['projected']) }} projected</span>@endif</td>
                    <td class="r">{{ $m($row['tax']) }}</td><td class="r">{{ $m($row['net']) }}</td>@endif</tr>
        @empty
            <tr><td colspan="{{ $hasRun ? 19 : 16 }}" class="c muted">No payroll in {{ $report['year'] }}.</td></tr>
        @endforelse
        <tr class="b total"><td></td><td>TOTAL ({{ $report['rows']->count() }})</td>
            @foreach ($monthNames as $n => $name)<td class="r">{{ $m($report['totals']['months'][$n]) }}</td>@endforeach
            <td class="r">{{ $m($report['totals']['earned']) }}</td><td class="r">{{ $m($report['totals']['accrued']) }}</td>
            @if ($hasRun)<td class="r">{{ $m($report['totals']['thirteenth']) }}</td><td class="r">{{ $m($report['totals']['tax']) }}</td><td class="r">{{ $m($report['totals']['net']) }}</td>@endif</tr>
    </tbody>
</table>
<p class="muted">Basic earned: basic pay less late, undertime, absences and leave without pay, by month of the cut-off. 13th month accrued: 1/12 of it.
    @if ($hasRun) 13th month pay: from the 13th month payroll, which also projects cut-offs with no payroll yet. @endif</p>
