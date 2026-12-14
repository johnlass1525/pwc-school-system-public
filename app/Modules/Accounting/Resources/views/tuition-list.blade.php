@php
    $rows = $this->rows();
    $year = $this->schoolYear();
    $m = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
    $years = \App\Modules\Accounting\Services\TuitionListService::YEARS;
    $ordinal = fn (int $y) => $y.match ($y) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' }.' Year';
    $canEdit = (bool) auth()->user()?->can('fees.setup');
@endphp

<x-filament-panels::page>
    <style>
        .tl-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .tl-table th { font-size: .74rem; font-weight: 700; text-align: left; padding: .35rem .45rem; border: 1px solid rgb(156 163 175 / .7); }
        .tl-table td { padding: .28rem .45rem; border: 1px solid rgb(156 163 175 / .45); white-space: nowrap; }
        .tl-table caption { font-weight: 700; padding: .4rem; border: 1px solid rgb(156 163 175 / .7); border-bottom: 0; }
        .tl-default td { opacity: .6; font-style: italic; }
        .tl-muted { opacity: .65; font-size: .85rem; }
        .tl-tag { font-size: .65rem; font-weight: 700; padding: 0 .3rem; border-radius: .25rem; background: rgb(99 102 241 / .18); margin-left: .3rem; }
    </style>

    {{ $this->form }}

    <x-filament::section>
        <p class="tl-muted" style="margin-bottom: .5rem">
            {{ $rows->count() }} {{ $rows->count() === 1 ? 'course' : 'courses' }}.
            Courses in italics have no tuition of their own and use the "All courses" College tuition.
        </p>
        <div style="overflow-x: auto">
            <table class="tl-table">
                <caption>LIST OF TUITION FEE FOR {{ $year?->name ? str_replace('-', ' - ', $year->name) : '' }}</caption>
                <thead>
                    <tr>
                        <th></th>
                        <th>Fee Type</th>
                        <th>Compute Per Hr?</th>
                        <th>ALL</th>
                        @foreach ($years as $y)
                            <th>{{ $ordinal($y) }}</th>
                        @endforeach
                        @if ($canEdit)
                            <th></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr @class(['tl-default' => $row['default']]) wire:key="tuition-{{ $row['program']->id }}">
                            <td>{{ $row['label'] }}@if ($row['evening'])<span class="tl-tag">EVENING</span>@endif</td>
                            <td>{{ $row['basis'] === \App\Modules\Accounting\Enums\FeeBasis::Fixed ? 'Total tuition' : 'Per unit' }}</td>
                            <td></td>
                            <td>{{ $m($row['all']) }}</td>
                            @foreach ($years as $y)
                                <td>{{ $m($row['years'][$y] ?? null) }}</td>
                            @endforeach
                            @if ($canEdit)
                                <td>
                                    <x-filament::link tag="button" size="sm" wire:click="mountAction('editTuition', { program: {{ $row['program']->id }} })">Edit</x-filament::link>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ 4 + count($years) + ($canEdit ? 1 : 0) }}" class="tl-muted" style="text-align: center">No courses found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-panels::page>
