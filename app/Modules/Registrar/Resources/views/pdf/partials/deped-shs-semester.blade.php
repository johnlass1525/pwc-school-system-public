{{--
    One Senior High semester on SF9-SHS: Core subjects, then Applied and Specialized subjects, two quarters and the
    semester final grade, then the general average for the semester.
    $semester: SchoolFormService::semesters() entry; $periods: period key => label.
--}}
@php
    $fmt = fn ($v) => $v === null ? '' : number_format((float) $v, 0);
    $quarters = array_keys($periods);
    $groups = [
        'Core Subjects' => $semester['rows']->filter(fn ($r) => $r['type'] === 'Core'),
        'Applied and Specialized Subjects' => $semester['rows']->reject(fn ($r) => $r['type'] === 'Core'),
    ];
@endphp
<table class="grid" style="margin-bottom: 6px;">
    <thead>
        <tr><th colspan="{{ count($quarters) + 2 }}" class="shade">{{ mb_strtoupper($semester['label']) }}</th></tr>
        <tr>
            <th rowspan="2" style="width: 62%;">Subjects</th>
            <th colspan="{{ count($quarters) }}">Quarter</th>
            <th rowspan="2" style="width: 16%;">Semester Final Grade</th>
        </tr>
        <tr>@foreach ($quarters as $i => $q)<th style="width: 9%;">{{ $i + 1 }}</th>@endforeach</tr>
    </thead>
    <tbody>
        @foreach ($groups as $title => $rows)
            <tr><td class="b i" colspan="{{ count($quarters) + 2 }}">{{ $title }}</td></tr>
            @forelse ($rows as $row)
                <tr>
                    <td class="indent">{{ $row['name'] }}</td>
                    @foreach ($quarters as $q)<td class="c">{{ $fmt($row['grades'][$q] ?? null) }}</td>@endforeach
                    <td class="c b">{{ $fmt($row['final']) }}</td>
                </tr>
            @empty
                <tr><td class="indent i">-</td>@foreach ($quarters as $q)<td></td>@endforeach<td></td></tr>
            @endforelse
        @endforeach
        <tr>
            <td class="r b" colspan="{{ count($quarters) + 1 }}">General Average for the Semester</td>
            <td class="c b">{{ $fmt($semester['average']) }}</td>
        </tr>
    </tbody>
</table>
