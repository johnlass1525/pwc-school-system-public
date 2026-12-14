@php
    $show = $this->show();
    $dropped = $show === 'dropped';
    $page = $this->pageOf($this->rows());
    $columns = $dropped ? 9 : 7;
    $college = null;
@endphp

<x-filament-panels::page>
    <style>
        .ea-bar { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; font-size: .85rem; margin-bottom: .5rem; }
        .ea-heading { text-align: center; font-weight: 700; font-size: .85rem; letter-spacing: .02em; margin: .25rem 0 .75rem; }
        .ea-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .ea-table th { text-align: left; font-weight: 700; padding: .4rem .45rem; border: 1px solid rgb(156 163 175 / .7); white-space: nowrap; }
        .ea-table td { padding: .25rem .45rem; border: 1px solid rgb(156 163 175 / .45); }
        .ea-table tr.ea-college td { font-weight: 700; background: rgb(156 163 175 / .12); }
        .ea-muted { opacity: .65; font-size: .85rem; text-align: center; padding: 1rem; }
        .ea-pages { display: flex; gap: .35rem; align-items: center; justify-content: flex-end; font-size: .8rem; margin-top: .6rem; }
        .ea-pages button { padding: .15rem .55rem; border: 1px solid rgb(156 163 175 / .6); border-radius: .35rem; }
        .ea-pages button[disabled] { opacity: .4; }
        .ea-select { border: 1px solid rgb(156 163 175 / .6); border-radius: .35rem; padding: .1rem 1.6rem .1rem .4rem; background-color: transparent; }
    </style>

    {{ $this->form }}

    <x-filament::section>
        <div class="ea-bar">
            <span>{{ number_format($page['total']) }} {{ $page['total'] === 1 ? 'subject' : 'subjects' }}</span>
            <label>Rows Per Page:
                <select wire:model.live="perPage" class="ea-select">
                    @foreach ([20, 40, 100, 'all'] as $size)
                        <option value="{{ $size }}">{{ $size === 'all' ? 'All' : $size }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="ea-heading">{{ \App\Modules\Registrar\Filament\Pages\Reports\EnrollmentActivity::HEADINGS[$show] }}</div>

        <div style="overflow-x: auto">
            <table class="ea-table">
                <thead>
                    <tr>
                        <th>ID Number</th>
                        <th>Student Name</th>
                        <th>Course and Year Level</th>
                        <th>Advised By</th>
                        <th>Advised Date</th>
                        <th>Subject Code</th>
                        <th>Subject Status</th>
                        @if ($dropped)
                            <th>Dropped By</th>
                            <th>Date Dropped</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($page['rows'] as $row)
                        @if ($row['college'] !== $college)
                            @php($college = $row['college'])
                            <tr class="ea-college"><td colspan="{{ $columns }}">{{ $college }}</td></tr>
                        @endif
                        <tr>
                            <td>{{ $row['student_no'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['course'] }}</td>
                            <td>{{ $row['advised_by'] }}</td>
                            <td>{{ $row['advised_on'] }}</td>
                            <td>{{ $row['code'] }}</td>
                            <td>{{ $row['status'] }}</td>
                            @if ($dropped)
                                <td>{{ $row['dropped_by'] }}</td>
                                <td>{{ $row['dropped_on'] }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $columns }}" class="ea-muted">No subjects for this school year and term.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($page['pages'] > 1)
            <div class="ea-pages">
                <button type="button" wire:click="goToPage({{ $this->page - 1 }})" @disabled($this->page <= 1)>Previous</button>
                <span>Page {{ $this->page }} of {{ $page['pages'] }}</span>
                <button type="button" wire:click="goToPage({{ $this->page + 1 }})" @disabled($this->page >= $page['pages'])>Next</button>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
