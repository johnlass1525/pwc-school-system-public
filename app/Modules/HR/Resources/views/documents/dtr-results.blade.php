@php
    $monthly = $filters['monthly'];
    $summary = ! $monthly && $filters['view_type'] === 'summary';
    $employeesPerSheet = (int) ($filters['employees_per_sheet'] ?? 1);
    $theme = app(\App\Support\SchoolTheme::class);
    $period = $from->format('M j, Y').' – '.$through->format('M j, Y');
    $hours = fn (int $minutes): string => ($filters['hour_format'] ?? false)
        ? sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60)
        : number_format($minutes / 60, 2);
@endphp

<section @class(['edtr-dtr-report', 'dtr-summary-report' => $summary]) aria-labelledby="dtr-report-title">
    @include('hr::documents.dtr-styles')
    <header class="dtr-result-header">
        <div>
            <p class="dtr-print-brand">{{ $theme->name() }}</p>
            <h2 id="dtr-report-title">{{ $monthly ? 'Monthly Daily Time Record' : ($summary ? 'DTR Summary' : 'Daily Time Record') }}</h2>
            <p>{{ $period }}</p>
        </div>
        @if ($reports->isNotEmpty())
            <div class="dtr-screen-only">
                <x-filament::button type="button" onclick="window.print()" icon="heroicon-o-printer">Print DTR</x-filament::button>
            </div>
        @endif
    </header>
    <p class="dtr-result-meta">
        {{ trans_choice('{1} :count employee|[0,*] :count employees', $pagination?->total() ?? $reports->count()) }}
        @if ($monthly)
            · Standard grace period {{ $graceMinutes }} min
        @endif
    </p>

    @if ($reports->isEmpty())
        <p class="dtr-empty">No employees match the report filters.</p>
    @elseif ($summary)
        <div class="dtr-table-wrap">
            <table class="dtr-table" aria-label="Employee DTR summary">
                <thead><tr>
                    <th scope="col">ID number</th>
                    <th scope="col">Name</th>
                    <th scope="col">College / Office</th>
                    <th scope="col">Position</th>
                    <th scope="col">Required hours</th>
                    <th scope="col">Hours worked</th>
                    @if ($filters['exceptions_only'] ?? false)
                        <th scope="col">Late (min)</th>
                        <th scope="col">Undertime (min)</th>
                    @endif
                    <th scope="col" class="dtr-screen-only">Details</th>
                </tr></thead>
                <tbody>
                    @foreach ($reports as $report)
                        <tr>
                            <td>{{ $report['employee']->employee_no }}</td>
                            <th scope="row">{{ $report['employee']->full_name }}</th>
                            <td>{{ $report['college_office'] ?: '—' }}</td>
                            <td>{{ $report['employee']->position?->title ?? '—' }}</td>
                            <td class="dtr-number">{{ $hours($report['totals']['required']) }}</td>
                            <td class="dtr-number">{{ $hours($report['totals']['worked']) }}</td>
                            @if ($filters['exceptions_only'] ?? false)
                                <td class="dtr-number">{{ $report['totals']['late'] }}</td>
                                <td class="dtr-number">{{ $report['totals']['undertime'] }}</td>
                            @endif
                            <td class="dtr-screen-only">
                                <x-filament::link :href="route('documents.dtr', [
                                    'employee' => $report['employee'], 'from' => $filters['from'], 'through' => $filters['through'],
                                    ...collect($filters)->only(['show_weekday', 'hour_format', 'show_updated', 'exceptions_only'])->map(fn ($value) => (int) $value)->all(),
                                ])">View</x-filament::link>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        @foreach ($reports->chunk($employeesPerSheet) as $sheet)
            <div @class(['dtr-sheet', 'dtr-sheet-paired' => $employeesPerSheet === 2])>
                @foreach ($sheet as $report)
                    @include('hr::documents.dtr-detail')
                @endforeach
            </div>
        @endforeach
    @endif

    @if ($pagination?->hasPages())
        <div class="dtr-screen-only dtr-pagination">{{ $pagination->links() }}</div>
    @endif
</section>
