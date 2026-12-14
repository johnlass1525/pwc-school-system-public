@php
    use App\Modules\Registrar\Services\ChecklistService;
    $units = fn ($u) => number_format((float) $u, 1);
    $credit = fn ($u) => rtrim(rtrim(number_format((float) $u, 2), '0'), '.');
@endphp

<x-filament-panels::page>
    <style>
        .re-header { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: .25rem 2rem; font-size: .875rem; }
        .re-header dl { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1.5rem; margin: 0; }
        .re-header dt { opacity: .75; }
        .re-header dd { font-weight: 700; margin: 0; }
        .re-bar { text-align: center; font-weight: 700; letter-spacing: .03em; padding: .4rem; background: rgba(214, 205, 150, .35); border-radius: .375rem; }
        .re-legend { font-size: .75rem; font-weight: 600; display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; margin: .5rem 0; }
        .re-legend span::before { content: ""; display: inline-block; width: .7rem; height: .7rem; margin-right: .35rem; vertical-align: -1px; background: var(--re-color); }
        .re-table { width: 100%; border-collapse: collapse; font-size: .85rem; }
        .re-table th { text-align: left; font-size: .72rem; font-weight: 700; text-transform: uppercase; padding: .4rem .6rem; }
        .re-table td { padding: .4rem .6rem; }
        .re-term td { padding-top: 1rem; font-weight: 700; text-decoration: underline; }
        .re-pass { --re-color: rgba(52, 160, 230, .45); background: rgba(52, 160, 230, .18); }
        .re-partial { --re-color: rgba(21, 143, 118, .5); background: rgba(21, 143, 118, .18); }
        .re-fail { --re-color: rgba(228, 82, 82, .45); background: rgba(228, 82, 82, .14); }
        .re-totals td { text-align: center; font-size: .72rem; font-weight: 700; padding-bottom: .75rem; }
        .re-totals span { margin: 0 .75rem; }
        .re-totals span:first-child { text-decoration: underline; }
        .re-muted { opacity: .65; font-size: .75rem; }
        @media (max-width: 768px) { .re-header { grid-template-columns: 1fr; } }
    </style>

    @if ($evaluation)
        @include('registrar::user-messages', ['messages' => \App\Modules\Registrar\Models\RegistrarMessage::query()->forStudent($evaluation['student'], 'course_evaluation')->get()->map->text()->all()])
    @endif

    {{ $this->form }}

    @if ($evaluation)
        @php
            $student = $evaluation['student'];
            $curriculum = $evaluation['curriculum'];
            $terms = $evaluation['terms'];
            if ($evaluation['others'] !== []) {
                $terms[] = ['label' => 'Other subjects taken', 'rows' => $evaluation['others']];
            }
        @endphp

        <x-filament::section>
            <div class="re-header">
                <dl>
                    <dt>Student name</dt><dd>{{ mb_strtoupper(collect([$student->first_name, $student->middle_name, $student->last_name, $student->suffix])->filter()->implode(' ')) }}</dd>
                    <dt>Course/Major</dt>
                    <dd>
                        {{ $evaluation['course'] ?? '-' }}@if ($curriculum?->major) / {{ mb_strtoupper($curriculum->major) }}@endif
                        @if ($curriculum) ({{ $curriculum->effective_school_year }})@endif
                    </dd>
                    <dt>Total units required for this course</dt><dd>{{ $curriculum ? $units($evaluation['totals']['units_required']) : '-' }}</dd>
                </dl>
                <dl>
                    <dt>Year</dt><dd>{{ $evaluation['year'] ?? '-' }}</dd>
                    <dt>Status</dt><dd>{{ $student->regularity?->getLabel() ?? '-' }}</dd>
                    <dt>Total units taken</dt><dd>{{ $units($evaluation['units_taken']) }}</dd>
                    <dt>{{ $evaluation['uses_points'] ? 'GWA' : 'General average' }}</dt>
                    <dd>{{ $evaluation['average'] === null ? '-' : number_format($evaluation['average'], $evaluation['uses_points'] ? 2 : 0) }}</dd>
                </dl>
            </div>
        </x-filament::section>

        <x-filament::section>
            <div class="re-bar">CURRICULUM RESIDENCY EVALUATION</div>

            @if ($evaluation['terms'] === [])
                <p class="re-muted" style="margin-top: .75rem">
                    {{ $curriculum ? 'The curriculum has no subjects yet.' : 'No curriculum assigned. Set the course and curriculum on the student record.' }}
                </p>
            @endif

            @if ($terms !== [])
                <div class="re-legend">
                    <span class="re-pass">Subjects having passing grade</span>
                    <span class="re-partial">Subjects having credited unit less than required unit</span>
                    <span class="re-fail">Subjects having failing grade</span>
                </div>

                <div style="overflow-x: auto">
                    <table class="re-table">
                        <thead>
                            <tr>
                                <th>Sub Code</th>
                                <th>Sub Desc</th>
                                <th>Total Unit</th>
                                <th>Credit Earned</th>
                                <th>Remark</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($terms as $term)
                                <tr class="re-term"><td colspan="5">{{ str_replace(' · ', ', ', $term['label']) }}</td></tr>
                                @foreach ($term['rows'] as $row)
                                    @php
                                        $passed = $row['status'] === ChecklistService::PASSED;
                                        $partial = $passed && $row['credit_earned'] !== null && $row['credit_earned'] < $row['units'];
                                    @endphp
                                    <tr @class(['re-pass' => $passed && ! $partial, 're-partial' => $partial, 're-fail' => $row['status'] === ChecklistService::FAILED])>
                                        <td>{{ $row['code'] }}</td>
                                        <td>
                                            {{ $row['name'] }}
                                            @if (filled($row['taken_as'] ?? null))<div class="re-muted">Taken as {{ $row['taken_as'] }}</div>@endif
                                        </td>
                                        <td>{{ $units($row['units']) }}(Unit)</td>
                                        <td>{{ $row['credit_earned'] === null ? '' : $credit($row['credit_earned']) }}</td>
                                        <td>
                                            @unless ($row['status'] === ChecklistService::NOT_TAKEN)
                                                {{ $row['status'] }}@if ($row['grade'] !== null) <strong>{{ $row['grade'] }}</strong>@endif
                                                @if ($row['term'])<div class="re-muted">{{ $row['term'] }}</div>@endif
                                            @endunless
                                        </td>
                                    </tr>
                                @endforeach
                                @isset($term['units'])
                                    <tr class="re-totals">
                                        <td colspan="5">
                                            <span>Total required units : {{ $units($term['units']) }}</span>
                                            <span>Total units credited : {{ $units($term['units_credited']) }}</span>
                                        </td>
                                    </tr>
                                @endisset
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
