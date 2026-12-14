{{-- Change of subjects > Add (and Add subject, other course): subjects that can be added; click one to choose its section and schedule. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <style>
        .asl-table { width: 100%; border-collapse: collapse; font-size: .82rem; }
        .asl-table th { text-align: left; font-size: .74rem; font-weight: 700; padding: .4rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .6); position: sticky; top: 0; background: var(--color-white, #fff); }
        .dark .asl-table th { background: rgb(24 24 27); }
        .asl-table td { padding: .4rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3); vertical-align: top; }
        .asl-row { cursor: pointer; }
        .asl-row:hover td { background: rgb(99 102 241 / .06); }
        .asl-chosen td { background: rgb(34 197 94 / .1); }
        .asl-muted { opacity: .7; font-size: .75rem; }
        .asl-search { width: 100%; max-width: 22rem; padding: .35rem .6rem; font-size: .82rem; border: 1px solid rgb(156 163 175 / .6); border-radius: .5rem; background: transparent; margin-bottom: .5rem; }
    </style>

    @if ($chosen)
        @php $pick = collect($rows)->firstWhere('id', $chosen); @endphp
        <div style="padding: .5rem .7rem; border: 1px solid rgb(34 197 94 / .5); border-radius: .5rem; margin-bottom: .6rem; font-size: .85rem">
            Chosen: <strong>{{ $pick['code'] ?? '' }}</strong> {{ $pick['name'] ?? '' }}
            @if ($section) · <strong>{{ $section }}</strong>@endif
            @if ($schedule)<div class="asl-muted">{{ $schedule }}</div>@endif
            <div style="margin-top: .25rem">
                <x-filament::link tag="button" size="sm" wire:click="mountAction('chooseSection', { subject: {{ $chosen }} })">Change section</x-filament::link>
                &nbsp;
                <x-filament::link tag="button" size="sm" color="danger" wire:click="clearChosenSubject">Clear</x-filament::link>
            </div>
        </div>
    @endif

    <div x-data="{ q: '' }">
        <input type="search" class="asl-search" placeholder="Search subject code or title" x-model.debounce.150ms="q">
        <div style="overflow: auto; max-height: 28rem">
            <table class="asl-table">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Units</th>
                        <th>Year / term</th>
                        <th>Sections</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr wire:key="add-subject-{{ $row['id'] }}"
                            @class(['asl-row', 'asl-chosen' => $chosen === $row['id']])
                            x-show="q === '' || @js(mb_strtolower($row['code'].' '.$row['name'])).includes(q.toLowerCase())"
                            wire:click="mountAction('chooseSection', { subject: {{ $row['id'] }} })">
                            <td><strong>{{ $row['code'] }}</strong> - {{ $row['name'] }}</td>
                            <td>{{ number_format($row['units'], 1) }}</td>
                            <td class="asl-muted">{{ $row['year'] ?? '' }}</td>
                            <td class="asl-muted">{{ $row['sections'] }} {{ $row['sections'] === 1 ? 'section' : 'sections' }}</td>
                            <td style="text-align: right; white-space: nowrap"><x-filament::link tag="button" size="sm">Choose section</x-filament::link></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="asl-muted">No subject to add from this list (already on the load, or no section has a class schedule for it this semester).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-dynamic-component>
