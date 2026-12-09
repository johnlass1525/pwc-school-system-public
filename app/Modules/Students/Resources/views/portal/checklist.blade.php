@use(App\Modules\Registrar\Services\ChecklistService)

@php
    $curriculum = $checklist['curriculum'];
    $terms = $checklist['terms'];
    if ($checklist['others'] !== []) {
        $terms[] = ['label' => 'Other subjects taken', 'rows' => $checklist['others']];
    }
    $formatUnits = fn (float $units): string => rtrim(rtrim(number_format($units, 2), '0'), '.');
@endphp

<article class="checklist-report" aria-labelledby="residency-title">
    <h2 id="residency-title">Student Residency Evaluation</h2>

    <div class="checklist-summary">
        <dl>
            <div><dt>Student ID</dt><dd class="checklist-id">{{ $student->student_no }}</dd></div>
            <div><dt>Student name</dt><dd>{{ $student->full_name }}</dd></div>
            <div>
                <dt>Course / Major</dt>
                <dd>
                    {{ $checklist['course'] ?? '—' }}
                    @if ($curriculum?->major)
                        · {{ $curriculum->major }}
                    @endif
                    @if ($curriculum)
                        <span class="checklist-detail">{{ $curriculum->effective_school_year ?? $curriculum->name }}</span>
                    @endif
                </dd>
            </div>
            <div><dt>Total units required</dt><dd>{{ $curriculum ? $formatUnits($checklist['totals']['units_required']) : '—' }}</dd></div>
        </dl>
        <dl>
            <div><dt>Year level</dt><dd>{{ $checklist['year'] ?? '—' }}</dd></div>
            <div><dt>Status</dt><dd>{{ $student->regularity?->getLabel() ?? '—' }}</dd></div>
            <div><dt>Total units taken</dt><dd>{{ $formatUnits($checklist['units_taken']) }}</dd></div>
            <div>
                <dt>{{ $checklist['uses_points'] ? 'GWA' : 'General average' }}</dt>
                <dd>{{ $checklist['average'] === null ? '—' : number_format($checklist['average'], $checklist['uses_points'] ? 2 : 0) }}</dd>
            </div>
        </dl>
    </div>

    <h3 id="curriculum-evaluation-title">Curriculum Residency Evaluation</h3>
    @if ($checklist['terms'] === [])
        <p class="portal-meta">
            {{ $curriculum ? 'There are no subjects in your assigned curriculum.' : 'You have no assigned curriculum.' }}
        </p>
    @endif

    @if ($terms !== [])
        <ul class="checklist-legend" aria-label="Subject highlights">
            <li class="checklist-passing">Passing grade</li>
            <li class="checklist-partial">Partial credit</li>
            <li class="checklist-failed">Failing grade</li>
        </ul>

        <div class="checklist-table" role="region" aria-labelledby="curriculum-evaluation-title" tabindex="0">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Sub Code</th>
                        <th scope="col">Sub Desc</th>
                        <th scope="col" class="checklist-units">Total Unit</th>
                        <th scope="col" class="checklist-units">Credit Earned</th>
                        <th scope="col">Remark</th>
                    </tr>
                </thead>
                @foreach ($terms as $term)
                    <tbody>
                        <tr class="checklist-term"><th scope="rowgroup" colspan="5">{{ $term['label'] }}</th></tr>
                        @foreach ($term['rows'] as $row)
                            @php
                                $passing = $row['status'] === ChecklistService::PASSED;
                                $partial = $passing && $row['credit_earned'] < $row['units'];
                            @endphp
                            <tr @class([
                                'checklist-passing' => $passing && ! $partial,
                                'checklist-partial' => $partial,
                                'checklist-failed' => $row['status'] === ChecklistService::FAILED,
                            ])>
                                <th scope="row">{{ $row['code'] }}</th>
                                <td>
                                    {{ $row['name'] }}
                                    @if (filled($row['taken_as'] ?? null))
                                        <span class="checklist-detail">Taken as {{ $row['taken_as'] }}</span>
                                    @endif
                                </td>
                                <td class="checklist-units">{{ $formatUnits($row['units']) }}</td>
                                <td class="checklist-units">{{ $row['credit_earned'] === null ? '' : $formatUnits($row['credit_earned']) }}</td>
                                <td>
                                    @unless ($row['status'] === ChecklistService::NOT_TAKEN)
                                        {{ $partial ? 'Passed · Partial credit' : $row['status'] }}
                                    @endunless
                                    @if ($row['grade'] !== null)
                                        <span class="checklist-grade">{{ number_format((float) $row['grade'], 2) }}</span>
                                    @endif
                                    @if ($row['term'])
                                        <span class="checklist-detail">{{ $row['term'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        @if (isset($term['units']))
                            <tr class="checklist-totals">
                                <td colspan="5">
                                    <span>Total required units <strong>{{ $formatUnits($term['units']) }}</strong></span>
                                    <span>Total units credited <strong>{{ $formatUnits($term['units_credited']) }}</strong></span>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                @endforeach
            </table>
        </div>
    @endif
</article>
