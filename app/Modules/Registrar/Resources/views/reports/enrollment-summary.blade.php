<style>
    .es-group { margin-bottom: 1.25rem; }
    .es-title { font-weight: 700; font-size: .85rem; text-transform: uppercase; padding: .3rem .4rem; background: rgba(168, 155, 104, .25); border: 1px solid #b5b5b5; border-bottom: 0; }
    .es-table { width: 100%; border-collapse: collapse; font-size: .72rem; }
    .es-table th { font-size: .68rem; font-weight: 700; text-transform: uppercase; text-align: center; padding: .3rem .25rem; border: 1px solid #b5b5b5; }
    .es-table td { padding: .25rem .3rem; border: 1px solid #b5b5b5; vertical-align: middle; }
    .es-table td.n { text-align: center; white-space: nowrap; }
    .es-table td.r { text-align: right; white-space: nowrap; }
    .es-table td.course { text-transform: uppercase; }
    .es-table tr.es-total td { font-weight: 700; }
    .es-muted { opacity: .65; font-size: .875rem; }
</style>
@if ($print ?? false)
    {{-- Printout: smaller type and fixed column widths so every year level fits across a landscape page. --}}
    <style>
        .es-group { margin-bottom: 8px; page-break-inside: auto; }
        .es-title { font-size: 7.5px; padding: 2px 3px; background: #ece7d3; border-color: #777; }
        .es-table { table-layout: fixed; font-size: 6.4px; }
        .es-table th { font-size: 5.8px; padding: 1.5px 1px; border-color: #777; background: #f3f0e4; }
        .es-table td { padding: 1px 2px; border-color: #777; line-height: 1.15; }
        .es-table th.course { width: 32%; }
        .es-table th.major { width: 11%; }
        .es-table th.total { width: 4%; }
    </style>
@endif

@if ($groups === null)
    <p class="es-muted">Choose the school year and term, then click Generate Report.</p>
@elseif ($groups === [])
    <p class="es-muted">No enrolled students for this school year and term.</p>
@else
    @php($blank = fn (int $n) => $n === 0 ? '' : $n)
    @foreach ($groups as $group)
        <div class="es-group">
            <div class="es-title">{{ ($groupLabel ?? null) ?: 'Course Program' }}: {{ $group['title'] }}</div>
            <div @unless ($print ?? false) style="overflow-x: auto" @endunless>
                <table class="es-table">
                    <thead>
                        <tr>
                            <th rowspan="2" class="course">Course</th>
                            <th rowspan="2" class="major">Major</th>
                            @foreach ($group['levels'] as $level)
                                <th colspan="3">{{ $level }}</th>
                            @endforeach
                            <th rowspan="2" class="total">Total</th>
                        </tr>
                        <tr>
                            @foreach ($group['levels'] as $level)
                                <th>M</th><th>F</th><th>T</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($group['rows'] as $i => $row)
                            <tr>
                                <td class="course">{{ $i > 0 && $group['rows'][$i - 1]['course'] === $row['course'] ? '' : $row['course'] }}</td>
                                <td>{{ $row['major'] }}</td>
                                @foreach ($row['counts'] as $count)
                                    <td class="n">{{ $blank($count['m']) }}</td>
                                    <td class="n">{{ $blank($count['f']) }}</td>
                                    <td class="n">{{ $count['t'] }}</td>
                                @endforeach
                                <td class="r">{{ $row['total'] }}</td>
                            </tr>
                        @endforeach
                        <tr class="es-total">
                            <td colspan="2">TOTAL</td>
                            @foreach ($group['totals']['counts'] as $count)
                                <td class="n">{{ $count['m'] }}</td>
                                <td class="n">{{ $count['f'] }}</td>
                                <td class="n">{{ $count['t'] }}</td>
                            @endforeach
                            <td class="r">{{ $group['totals']['total'] }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
    @if (count($groups) > 1)
        <p style="font-weight: 700; text-align: right">GRAND TOTAL : {{ array_sum(array_map(fn ($g) => $g['totals']['total'], $groups)) }}</p>
    @endif
@endif
