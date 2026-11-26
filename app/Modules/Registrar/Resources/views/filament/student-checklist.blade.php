@php
    use App\Modules\Registrar\Services\ChecklistService;
    $fmtUnits = fn ($u) => rtrim(rtrim(number_format((float) $u, 1), '0'), '.');
    $fmtGrade = fn ($g) => $g === null ? '' : number_format((float) $g, $gradeDecimals ?? 2);
@endphp

<x-filament-panels::page>
    <style>
        .ck-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .ck-table th { text-align: left; font-weight: 600; padding: .5rem .75rem; border-bottom: 1px solid rgba(127,127,127,.25); opacity: .8; }
        .ck-table td { padding: .5rem .75rem; border-bottom: 1px solid rgba(127,127,127,.12); vertical-align: middle; }
        .ck-c { text-align: center; }
        .ck-muted { opacity: .6; font-size: .8rem; }
        .ck-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; }
        .ck-stat-value { font-size: 1.5rem; font-weight: 700; }
        .ck-warn { color: rgb(217 119 6); font-size: .8rem; }
    </style>

    @if (! $curriculum)
        <x-filament::section>
            <x-filament::empty-state
                heading="No curriculum assigned"
                description="Set the student's Course and Curriculum on the Edit page (Senior High and College students), or enroll them in a program."
                icon="heroicon-o-academic-cap"
            />
        </x-filament::section>
    @else
        <x-filament::section>
            <div class="ck-stats">
                <div>
                    <div class="ck-muted">Course</div>
                    <div style="font-weight:600">{{ $student->program?->code }} - {{ $student->program?->name }}</div>
                </div>
                <div>
                    <div class="ck-muted">Curriculum</div>
                    <div style="font-weight:600">{{ $curriculum->label }}</div>
                </div>
                <div>
                    <div class="ck-muted">Units earned</div>
                    <div class="ck-stat-value">{{ $fmtUnits($totals['units_earned']) }} <span class="ck-muted">/ {{ $fmtUnits($totals['units_required']) }}</span></div>
                </div>
                <div>
                    <div class="ck-muted">Subjects passed</div>
                    <div class="ck-stat-value">{{ $totals['passed'] }} <span class="ck-muted">/ {{ $totals['subjects'] }}</span></div>
                </div>
                <div>
                    <div class="ck-muted">Currently enrolled</div>
                    <div class="ck-stat-value">{{ $fmtUnits($totals['units_in_progress']) }} <span class="ck-muted">units</span></div>
                </div>
            </div>
        </x-filament::section>

        @foreach ($terms as $term)
            <x-filament::section :heading="$term['label']" :description="$fmtUnits($term['units']).' units'" collapsible>
                <table class="ck-table">
                    <thead>
                        <tr>
                            <th style="width: 110px;">Code</th>
                            <th>Descriptive title</th>
                            <th class="ck-c" style="width: 60px;">Units</th>
                            <th style="width: 150px;">Prerequisites</th>
                            <th class="ck-c" style="width: 70px;">Grade</th>
                            <th style="width: 120px;">Status</th>
                            <th style="width: 190px;">Term taken</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($term['rows'] as $row)
                            <tr>
                                <td style="font-weight:600">{{ $row['code'] }}</td>
                                <td>
                                    {{ $row['name'] }}
                                    @if ($row['taken_as'] ?? null)
                                        <div class="ck-muted">Taken as {{ $row['taken_as'] }}</div>
                                    @endif
                                    @if ($row['unmet'] && $row['status'] !== ChecklistService::IN_PROGRESS)
                                        <div class="ck-warn">Can't take yet: needs {{ $row['unmet'] }}</div>
                                    @endif
                                </td>
                                <td class="ck-c">{{ $fmtUnits($row['units']) }}</td>
                                <td class="ck-muted">{{ $row['prerequisites'] ?: '-' }}</td>
                                <td class="ck-c" style="font-weight:600">{{ $fmtGrade($row['grade']) }}</td>
                                <td>
                                    <x-filament::badge :color="ChecklistService::color($row['status'])">{{ $row['status'] }}</x-filament::badge>
                                    @if ($row['attempts'] > 1)
                                        <span class="ck-muted">{{ $row['attempts'] }} attempts</span>
                                    @endif
                                </td>
                                <td class="ck-muted">{{ $row['term'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        @endforeach

        @if ($others)
            <x-filament::section heading="Other subjects taken" description="Not part of this curriculum (e.g. before shifting course, or electives).">
                <table class="ck-table">
                    <thead>
                        <tr>
                            <th style="width: 110px;">Code</th><th>Descriptive title</th><th class="ck-c" style="width: 60px;">Units</th>
                            <th class="ck-c" style="width: 70px;">Grade</th><th style="width: 120px;">Status</th><th style="width: 190px;">Term taken</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($others as $row)
                            <tr>
                                <td style="font-weight:600">{{ $row['code'] }}</td>
                                <td>{{ $row['name'] }}</td>
                                <td class="ck-c">{{ $fmtUnits($row['units']) }}</td>
                                <td class="ck-c" style="font-weight:600">{{ $fmtGrade($row['grade']) }}</td>
                                <td><x-filament::badge :color="ChecklistService::color($row['status'])">{{ $row['status'] }}</x-filament::badge></td>
                                <td class="ck-muted">{{ $row['term'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
