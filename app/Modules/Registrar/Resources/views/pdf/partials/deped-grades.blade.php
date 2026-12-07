{{--
    Learning areas of one school year (Elementary / Junior High) on SF9 and SF10: quarterly ratings, final rating and
    remarks, MAPEH components indented under MAPEH, then the general average.
    $record: SchoolFormService::record(); $finalLabel: column title; $quarterLabel: group title.
--}}
@php
    $fmt = fn ($v) => $v === null ? '' : number_format((float) $v, 0);
    $quarters = array_keys($record['periods']);
    $mapehDone = false;
@endphp
<table class="grid">
    <thead>
        <tr>
            <th rowspan="2" style="width: 40%;">LEARNING AREAS</th>
            <th colspan="{{ count($quarters) }}">{{ $quarterLabel ?? 'Quarter' }}</th>
            <th rowspan="2" style="width: 13%;">{{ $finalLabel ?? 'Final Grade' }}</th>
            <th rowspan="2" style="width: 14%;">Remarks</th>
        </tr>
        <tr>
            @foreach ($quarters as $i => $q)<th style="width: 7%;">{{ $i + 1 }}</th>@endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($record['rows'] as $row)
            @php($inMapeh = mb_strtoupper((string) $row['group']) === 'MAPEH')
            @if ($inMapeh && ! $mapehDone)
                @php($mapehDone = true)
                <tr><td class="b">MAPEH</td>@foreach ($quarters as $q)<td></td>@endforeach<td></td><td></td></tr>
            @endif
            <tr>
                <td class="{{ $inMapeh ? 'indent' : '' }}">{{ $row['name'] }}</td>
                @foreach ($quarters as $q)<td class="c">{{ $fmt($row['grades'][$q] ?? null) }}</td>@endforeach
                <td class="c b">{{ $fmt($row['final']) }}</td>
                <td class="c">{{ $row['remark'] }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ count($quarters) + 3 }}" class="c i">No learning areas recorded.</td></tr>
        @endforelse
        <tr>
            <td class="r b" colspan="{{ count($quarters) + 1 }}">General Average</td>
            <td class="c b">{{ $fmt($record['average']) }}</td>
            <td class="c">{{ $record['average'] === null ? '' : ($record['hasFailed'] || $record['average'] < 75 ? 'Failed' : 'Passed') }}</td>
        </tr>
    </tbody>
</table>
