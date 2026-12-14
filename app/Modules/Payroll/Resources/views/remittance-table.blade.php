@php $m = fn ($v) => number_format((float) $v, 2); @endphp
<table class="grid fees-table">
    <thead><tr><th>#</th><th>Employee</th><th>{{ $report['id_label'] }}</th>@foreach ($report['columns'] as $label)<th class="r">{{ $label }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($report['rows'] as $row)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $row['name'] }} <span class="muted">({{ $row['employee_no'] }})</span></td><td>{{ $row['id_no'] ?: '-' }}</td>
                @foreach ($report['columns'] as $key => $label)<td class="r">{{ $m($row[$key]) }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ 3 + count($report['columns']) }}" class="c muted">No posted payroll in this month.</td></tr>
        @endforelse
        <tr class="b total"><td></td><td>TOTAL ({{ $report['rows']->count() }})</td><td></td>@foreach ($report['columns'] as $key => $label)<td class="r">{{ $m($report['totals'][$key]) }}</td>@endforeach</tr>
    </tbody>
</table>
