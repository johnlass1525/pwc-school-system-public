@php
    $employee = $report['employee'];
    $totals = $report['totals'];
    $formatClock = fn (?string $value): string => $value ? \Illuminate\Support\Carbon::createFromTimeString($value)->format($clockFormat) : '';
@endphp

<article class="dtr-employee" aria-label="DTR for {{ $employee->full_name }}">
    <header class="dtr-employee-header">
        <div class="dtr-heading-content">
            @if ($standalone && ! $summary)
                <img class="dtr-logo" src="{{ $theme->logoUrl() }}" alt="" width="44" height="44">
            @endif
            <div>
                @if ($standalone && ! $summary)
                    <p class="dtr-school-name">{{ $theme->name() }} · Daily Time Record</p>
                @endif
                <h3>{{ $employee->full_name }}</h3>
                <p>{{ $employee->employee_no }}{{ $report['college_office'] ? ' · '.$report['college_office'] : '' }}{{ $employee->position?->title ? ' · '.$employee->position->title : '' }}</p>
            </div>
        </div>
        <p>{{ $period }}</p>
    </header>
    <div class="dtr-table-wrap">
        <table class="dtr-table dtr-detail-table" aria-label="Daily time entries">
            <thead>
                <tr>
                    <th scope="col" rowspan="2">Date</th>
                    <th scope="colgroup" colspan="4">First interval</th>
                    <th scope="colgroup" colspan="4">Additional intervals</th>
                    <th scope="col" rowspan="2">Hours worked</th>
                    <th scope="col" rowspan="2">OT</th>
                    <th scope="col" rowspan="2">AWOL</th>
                    <th scope="col" rowspan="2">Remarks</th>
                </tr>
                <tr>
                    @for ($interval = 0; $interval < 2; $interval++)
                        <th scope="col">In</th><th scope="col">Late<br>(min)</th>
                        <th scope="col">Out</th><th scope="col">UT<br>(min)</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @forelse ($report['rows'] as $row)
                    @php
                        $first = $row['punches']->first();
                        $additional = $row['punches']->slice(1);
                    @endphp
                    <tr @class(['dtr-day-muted' => $row['status'], 'dtr-holiday-row' => $row['is_holiday']])>
                        <th scope="row" class="dtr-date">
                            <time datetime="{{ $row['date']->toDateString() }}">{{ $row['date']->format(($filters['show_weekday'] ?? false) ? 'D, M j' : 'M j') }}</time>
                            @if (($filters['show_updated'] ?? false) && $row['updated'])
                                <abbr title="Manually updated">*</abbr>
                            @endif
                        </th>
                        <td class="dtr-clock">{{ $formatClock($first['in']) }}</td>
                        <td class="dtr-number">{{ $row['late'] ?: '' }}</td>
                        <td class="dtr-clock">{{ $formatClock($first['out']) }}</td>
                        <td class="dtr-number">{{ $additional->isEmpty() && $row['undertime'] ? $row['undertime'] : '' }}</td>
                        <td class="dtr-clock">
                            @foreach ($additional as $pair)
                                <div>{{ $formatClock($pair['in']) }}</div>
                            @endforeach
                        </td>
                        <td></td>
                        <td class="dtr-clock">
                            @foreach ($additional as $pair)
                                <div>{{ $formatClock($pair['out']) }}</div>
                            @endforeach
                        </td>
                        <td class="dtr-number">{{ $additional->isNotEmpty() && $row['undertime'] ? $row['undertime'] : '' }}</td>
                        <td class="dtr-number">{{ $row['worked'] ? $hours($row['worked']) : '' }}</td>
                        <td></td>
                        <td class="dtr-number">{{ $row['awol'] ? $hours($row['awol']) : '' }}</td>
                        <td>
                            @if ($row['is_holiday'])
                                <div><strong>Holiday · {{ $row['status'] }}</strong></div>
                            @elseif ($row['status'])
                                <div>{{ $row['status'] }}</div>
                            @endif
                            @foreach (array_filter([$row['exception'], $showRemarks ? $row['remarks'] : null]) as $remark)
                                <div>{{ $remark }}</div>
                            @endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="13">No tardiness or undertime entries for this period.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" colspan="2">Total</th>
                    <td class="dtr-number">{{ $totals['late'] }}</td>
                    <td colspan="5">{{ trans_choice('{1} :count day worked|[0,*] :count days worked', $totals['days_worked']) }}</td>
                    <td class="dtr-number">{{ $totals['undertime'] }}</td>
                    <td class="dtr-number">{{ $hours($totals['worked']) }}</td>
                    <td></td>
                    <td class="dtr-number">{{ $hours($totals['awol']) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
    @if ($filters['show_exception_summary'] ?? false)
        <dl class="dtr-exception-summary">
            <div><dt>Total late</dt><dd>{{ $totals['late'] }} min</dd></div>
            <div><dt>Total undertime</dt><dd>{{ $totals['undertime'] }} min</dd></div>
            <div><dt>AWOL hours</dt><dd>{{ $hours($totals['awol']) }}</dd></div>
        </dl>
    @endif
    <footer class="dtr-employee-footer">
        <span>Prepared by {{ $printedBy }}</span>
        <span>Generated {{ now()->format('M j, Y g:i A') }}</span>
    </footer>
</article>
