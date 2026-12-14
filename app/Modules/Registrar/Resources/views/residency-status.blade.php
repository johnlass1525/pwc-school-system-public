@php
    $units = fn ($u) => number_format((float) $u, 1);
    $credit = fn ($u) => rtrim(rtrim(number_format((float) $u, 2), '0'), '.');
@endphp

<x-filament-panels::page>
    <style>
        .rs-header { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: .25rem 2rem; font-size: .875rem; }
        .rs-header dl { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1.5rem; margin: 0; align-content: start; }
        .rs-header dt { opacity: .8; }
        .rs-header dd { font-weight: 700; margin: 0; }
        .rs-bar { text-align: center; font-weight: 700; letter-spacing: .03em; padding: .35rem; color: #fff; background: #b8b08e; }
        .rs-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
        .rs-table th { text-align: left; font-size: .72rem; font-weight: 700; text-transform: uppercase; padding: .3rem .6rem; vertical-align: bottom; }
        .rs-table td { padding: .2rem .6rem; }
        .rs-table .c { text-align: center; }
        .rs-term td { padding-top: .6rem; font-size: .78rem; font-weight: 700; text-decoration: underline; }
        .rs-total td { text-align: center; font-style: italic; padding: .6rem 0 1rem; }
        .rs-courses td { padding: .3rem .6rem; font-size: .78rem; }
        .rs-muted { opacity: .65; font-size: .8rem; }
        @media (max-width: 768px) { .rs-header { grid-template-columns: 1fr; } }
    </style>

    @include('registrar::user-messages', ['messages' => $status['messages'] ?? []])

    {{ $this->form }}

    @if ($status)
        @php $student = $status['student']; @endphp

        <x-filament::section>
            <div class="rs-header">
                <dl>
                    <dt>Student name :</dt>
                    <dd>{{ mb_strtoupper(collect([$student->first_name, $student->middle_name, $student->last_name, $student->suffix])->filter()->implode(' ')) }}</dd>
                    <dt>Course/Major :</dt>
                    <dd>{{ $status['course'] ?? '-' }}@if ($status['curriculum_year'])/ ({{ $status['curriculum_year'] }})@endif</dd>
                    @unless ($hideUnits)
                        <dt>Total units required for this course :</dt>
                        <dd>{{ $status['units_required'] === null ? '-' : $units($status['units_required']) }}</dd>
                    @endunless
                </dl>
                <dl>
                    <dt>Year :</dt><dd>{{ $status['year'] ?? '-' }}</dd>
                    <dt>Status:</dt><dd>{{ $status['status'] ?? '-' }}</dd>
                    @unless ($hideUnits)
                        <dt>Total Credit Earned:</dt><dd>{{ $units($status['credit_earned']) }}</dd>
                    @endunless
                    @unless ($hideGwa)
                        <dt>{{ $status['uses_points'] ? 'GWA' : 'General average' }} :</dt>
                        <dd>{{ $status['gwa'] === null ? '-' : number_format($status['gwa'], $status['uses_points'] ? 2 : 0) }}</dd>
                    @endunless
                </dl>
            </div>
        </x-filament::section>

        <x-filament::section>
            @if ($status['courses'] !== [])
                <div class="rs-bar">UNDERGRADUATE</div>
                <table class="rs-table rs-courses">
                    <thead>
                        <tr><th style="width: 2.5rem"></th><th>Course</th><th>Major</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($status['courses'] as $course)
                            <tr>
                                <td>
                                    <input type="radio" name="rs-course" value="{{ $course['id'] }}" @checked($course['id'] === $status['program_id'])
                                        disabled aria-label="{{ $course['name'] }}">
                                </td>
                                <td>{{ $course['name'] }}</td>
                                <td>{{ $course['major'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <div class="rs-bar" style="margin-top: .5rem">- TOR ENTRIES FROM CURRENT SCHOOL -</div>

            @if ($status['terms'] === [])
                <p class="rs-muted" style="margin-top: .75rem">No subjects taken in this school yet.</p>
            @else
                <div style="overflow-x: auto">
                    <table class="rs-table">
                        <thead>
                            <tr>
                                <th rowspan="2">Subject_Code</th>
                                <th rowspan="2">Subject_Desc</th>
                                <th colspan="2" class="c">Units</th>
                                <th rowspan="2" class="c">Credits Earned</th>
                                <th rowspan="2">Grade</th>
                                <th rowspan="2">Remarks</th>
                            </tr>
                            <tr><th class="c">Lec</th><th class="c">Lab</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($status['terms'] as $term)
                                <tr class="rs-term"><td colspan="7">{{ $term['label'] }}</td></tr>
                                @foreach ($term['rows'] as $row)
                                    <tr>
                                        <td>{{ $row['code'] }}</td>
                                        <td>{{ $row['name'] }}</td>
                                        <td class="c">{{ $units($row['lec']) }}</td>
                                        <td class="c">{{ $units($row['lab']) }}</td>
                                        <td class="c">{{ $credit($row['credit']) }}</td>
                                        <td>{{ $row['grade'] }}</td>
                                        <td>{{ $row['remark'] }}</td>
                                    </tr>
                                @endforeach
                                @unless ($hideUnits)
                                    <tr class="rs-total">
                                        <td colspan="7">Total units completed for this semester : <strong>{{ $units($term['units_completed']) }}</strong></td>
                                    </tr>
                                @endunless
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
