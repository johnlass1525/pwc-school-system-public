{{--
    A clickable list for a form field: clicking a row opens a popup action to choose (Change schedule, Move students).
    $headers: column titles; $rows: [id, cells (array of strings; the first is bold), disabled?]; $action / $argument: the
    page action mounted with { argument: id }; $chosen: chosen row id; $chosenText / $chosenNote: shown above the list;
    $clear: page method that clears the choice; $empty: text when there are no rows; $button: row link text.
--}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <style>
        .pl-table { width: 100%; border-collapse: collapse; font-size: .82rem; }
        .pl-table th { text-align: left; font-size: .74rem; font-weight: 700; padding: .4rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .6); }
        .pl-table td { padding: .4rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3); vertical-align: top; }
        .pl-row { cursor: pointer; }
        .pl-row:hover td { background: rgb(99 102 241 / .06); }
        .pl-chosen td { background: rgb(34 197 94 / .1); }
        .pl-off td { opacity: .55; cursor: not-allowed; }
        .pl-muted { opacity: .7; font-size: .75rem; }
    </style>

    @if ($chosen && $chosenText)
        <div style="padding: .5rem .7rem; border: 1px solid rgb(34 197 94 / .5); border-radius: .5rem; margin-bottom: .6rem; font-size: .85rem">
            Chosen: <strong>{{ $chosenText }}</strong>
            @if ($chosenNote)<div class="pl-muted">{{ $chosenNote }}</div>@endif
            <div style="margin-top: .25rem">
                <x-filament::link tag="button" size="sm" wire:click="mountAction('{{ $action }}', { {{ $argument }}: {{ $chosen }} })">Change</x-filament::link>
                &nbsp;
                <x-filament::link tag="button" size="sm" color="danger" wire:click="{{ $clear }}">Clear</x-filament::link>
            </div>
        </div>
    @endif

    <div style="overflow: auto; max-height: 28rem">
        <table class="pl-table">
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        <th>{{ $header }}</th>
                    @endforeach
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php $off = (bool) ($row['disabled'] ?? false); @endphp
                    <tr wire:key="pick-{{ $action }}-{{ $row['id'] }}"
                        @class(['pl-row' => ! $off, 'pl-off' => $off, 'pl-chosen' => (string) $chosen === (string) $row['id']])
                        @unless ($off) wire:click="mountAction('{{ $action }}', { {{ $argument }}: {{ $row['id'] }} })" @endunless>
                        @foreach ($row['cells'] as $i => $cell)
                            <td @class(['pl-muted' => $i > 1])>@if ($i === 0)<strong>{{ $cell }}</strong>@else{{ $cell }}@endif</td>
                        @endforeach
                        <td style="text-align: right; white-space: nowrap">
                            @unless ($off)<x-filament::link tag="button" size="sm">{{ $button }}</x-filament::link>@endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($headers) + 1 }}" class="pl-muted">{{ $empty }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-dynamic-component>
