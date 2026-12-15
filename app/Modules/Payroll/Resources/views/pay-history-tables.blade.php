@php $m = fn ($v) => number_format((float) $v, 2); @endphp
@if ($view === 'item')
    @if (! $report['item'])
        <p class="fees-muted">Choose an earning or deduction.</p>
    @else
        <p class="b">{{ $report['kind'] === 'deductions' ? 'Deduction' : 'Earning' }}: {{ $report['item'] }}</p>
        <table class="grid fees-table">
            <thead><tr><th>#</th><th>Employee</th>@foreach ($report['columns'] as $label)<th class="r">{{ $label }}</th>@endforeach<th class="r">Total</th></tr></thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $row['name'] }} <span class="muted">({{ $row['employee_no'] }})</span></td>
                        @foreach ($report['columns'] as $id => $label)<td class="r">{{ array_key_exists($id, $row['amounts']) ? $m($row['amounts'][$id]) : '-' }}</td>@endforeach
                        <td class="r b">{{ $m($row['total']) }}</td></tr>
                @empty
                    <tr><td colspan="{{ 3 + count($report['columns']) }}" class="c muted">No amounts in these months.</td></tr>
                @endforelse
                <tr class="b total"><td></td><td>TOTAL ({{ count($report['rows']) }})</td>@foreach ($report['columns'] as $id => $label)<td class="r">{{ $m($report['totals'][$id]) }}</td>@endforeach<td class="r">{{ $m($report['totals']['total']) }}</td></tr>
            </tbody>
        </table>
    @endif
@else
    @php $cols = 5 + count($report['earnings']) + count($report['deductions']); @endphp
    <table class="grid fees-table">
        <thead>
            <tr><th rowspan="2">Payroll</th>
                @if ($report['earnings'])<th colspan="{{ count($report['earnings']) }}" class="c">Earnings</th>@endif
                <th rowspan="2" class="r">Gross</th>
                @if ($report['deductions'])<th colspan="{{ count($report['deductions']) }}" class="c">Deductions</th>@endif
                <th rowspan="2" class="r">Total ded.</th><th rowspan="2" class="r">Net pay</th></tr>
            <tr>@foreach ($report['earnings'] as $name)<th class="r">{{ $name }}</th>@endforeach @foreach ($report['deductions'] as $name)<th class="r">{{ $name }}</th>@endforeach</tr>
        </thead>
        <tbody>
            @forelse ($report['employees'] as $employee)
                <tr class="group"><td colspan="{{ $cols }}">{{ $employee['name'] }} ({{ $employee['employee_no'] }})</td></tr>
                @foreach ($employee['rows'] as $row)
                    <tr class="{{ $row['outside'] ? 'muted' : '' }}"><td>{{ $row['payroll'] }}@if ($row['draft']) <span class="muted">(draft)</span>@endif</td>
                        @foreach ($report['earnings'] as $name)<td class="r">{{ array_key_exists($name, $row['earnings']) ? $m($row['earnings'][$name]) : '' }}</td>@endforeach
                        <td class="r">{{ $row['gross'] !== null ? $m($row['gross']) : '' }}</td>
                        @foreach ($report['deductions'] as $name)<td class="r">{{ array_key_exists($name, $row['deductions']) ? $m($row['deductions'][$name]) : '' }}</td>@endforeach
                        <td class="r">{{ $row['total_deductions'] !== null ? $m($row['total_deductions']) : '' }}</td><td class="r b">{{ $row['net'] !== null ? $m($row['net']) : '' }}</td></tr>
                @endforeach
                @if (count($employee['rows']) > 1 || count($report['employees']) === 1)
                    <tr class="b"><td>Total</td>
                        @foreach ($report['earnings'] as $name)<td class="r">{{ isset($employee['totals']['earnings'][$name]) ? $m($employee['totals']['earnings'][$name]) : '' }}</td>@endforeach
                        <td class="r">{{ $m($employee['totals']['gross']) }}</td>
                        @foreach ($report['deductions'] as $name)<td class="r">{{ isset($employee['totals']['deductions'][$name]) ? $m($employee['totals']['deductions'][$name]) : '' }}</td>@endforeach
                        <td class="r">{{ $m($employee['totals']['total_deductions']) }}</td><td class="r">{{ $m($employee['totals']['net']) }}</td></tr>
                @endif
            @empty
                <tr><td colspan="{{ $cols }}" class="c muted">No payroll in these months.</td></tr>
            @endforelse
            @if (count($report['employees']) > 1)
                <tr class="b total"><td>TOTAL ({{ count($report['employees']) }} employees)</td>
                    @foreach ($report['earnings'] as $name)<td class="r">{{ $m($report['totals']['earnings'][$name] ?? 0) }}</td>@endforeach
                    <td class="r">{{ $m($report['totals']['gross']) }}</td>
                    @foreach ($report['deductions'] as $name)<td class="r">{{ $m($report['totals']['deductions'][$name] ?? 0) }}</td>@endforeach
                    <td class="r">{{ $m($report['totals']['total_deductions']) }}</td><td class="r">{{ $m($report['totals']['net']) }}</td></tr>
            @endif
        </tbody>
    </table>
@endif
