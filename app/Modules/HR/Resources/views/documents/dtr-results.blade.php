@php
    $monthly = $filters['monthly'];
    $summary = ! $monthly && $filters['view_type'] === 'summary';
    $standalone ??= false;
    $selectedEmployeeId ??= null;
    $printDetail = $standalone && $summary && $selectedEmployeeId !== null
        ? $reports->firstWhere('employee.id', $selectedEmployeeId)
        : null;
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
        <div class="dtr-heading-content">
            @if ($standalone && $summary)
                <img class="dtr-logo" src="{{ $theme->logoUrl() }}" alt="" width="44" height="44">
            @endif
            <div>
                @if ($standalone && $summary)
                    <p class="dtr-school-name">{{ $theme->name() }}</p>
                @endif
                <h2 id="dtr-report-title">{{ $monthly ? 'Monthly Daily Time Record' : ($summary ? 'DTR Summary' : 'Daily Time Record') }}</h2>
                <p>{{ $period }}</p>
            </div>
        </div>
        @if ($reports->isNotEmpty())
            <div class="dtr-screen-only">
                @if ($standalone)
                    <x-filament::button type="button" onclick="window.print()" icon="heroicon-o-printer">Print DTR</x-filament::button>
                @else
                    <x-filament::button tag="a" :href="$printUrl" target="_blank" rel="noopener" icon="heroicon-o-printer"
                        onclick="
                            const printWindow = window.open(this.href, '_blank', 'popup,width=960,height=700');
                            if (printWindow) {
                                event.preventDefault();
                                printWindow.opener = null;
                                printWindow.focus();
                            }
                        ">Print DTR</x-filament::button>
                @endif
            </div>
        @endif
    </header>
    <p class="dtr-result-meta">
        {{ trans_choice('{1} :count employee|[0,*] :count employees', $pagination?->total() ?? $reports->count()) }}
        @if ($monthly)
            · Standard grace period {{ $graceMinutes }} min
        @endif
    </p>

    @if ($summary && $holidays->isNotEmpty())
        <section class="dtr-holidays" aria-label="Holidays in this period">
            <h3>Holidays in this period</h3>
            <ul>
                @foreach ($holidays as $holiday)
                    <li>
                        <time datetime="{{ $holiday->holiday_date->toDateString() }}">{{ $holiday->holiday_date->format('M j, Y') }}</time>
                        · {{ $holiday->name }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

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
                    @unless ($standalone)
                        <th scope="col" class="dtr-screen-only">Details</th>
                    @endunless
                </tr></thead>
                <tbody>
                    @foreach ($reports as $report)
                        @php
                            $employeeId = $report['employee']->id;
                            $detailsOpen = ! $standalone && $selectedEmployeeId === $employeeId;
                        @endphp
                        <tr wire:key="dtr-summary-{{ $employeeId }}">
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
                            @unless ($standalone)
                                <td class="dtr-screen-only">
                                    <x-filament::link tag="button" type="button" wire:click="toggleDtrEmployee({{ $employeeId }})"
                                        :aria-expanded="$detailsOpen ? 'true' : 'false'">
                                        {{ $detailsOpen ? 'Hide details' : 'View details' }}
                                    </x-filament::link>
                                </td>
                            @endunless
                        </tr>
                        @if ($detailsOpen)
                            <tr class="dtr-inline-detail dtr-screen-only" wire:key="dtr-detail-{{ $employeeId }}">
                                <td colspan="{{ ($filters['exceptions_only'] ?? false) ? 9 : 7 }}">
                                    @include('hr::documents.dtr-detail')
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($printDetail)
            @include('hr::documents.dtr-detail', ['report' => $printDetail])
        @endif
    @else
        @foreach ($reports->chunk($employeesPerSheet) as $sheet)
            <div @class(['dtr-sheet', 'dtr-sheet-paired' => $employeesPerSheet === 2])>
                @foreach ($sheet as $report)
                    @include('hr::documents.dtr-detail')
                @endforeach
            </div>
        @endforeach
    @endif

    @if (! $standalone && $pagination?->hasPages())
        <div class="dtr-screen-only dtr-pagination">{{ $pagination->links() }}</div>
    @endif
</section>
