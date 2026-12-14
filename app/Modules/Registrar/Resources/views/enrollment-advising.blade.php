{{-- Enroll student > Irregular load (advising): every subject the student may take; click one to choose its section and schedule. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <style>
        .adv-table { width: 100%; border-collapse: collapse; font-size: .82rem; }
        .adv-table th { text-align: left; font-size: .74rem; font-weight: 700; padding: .4rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .6); }
        .adv-table td { padding: .4rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3); vertical-align: top; }
        .adv-row { cursor: pointer; }
        .adv-row:hover td { background: rgb(99 102 241 / .06); }
        .adv-chosen td { background: rgb(34 197 94 / .08); }
        .adv-locked td { opacity: .55; cursor: not-allowed; }
        .adv-muted { opacity: .7; font-size: .75rem; }
        .adv-warn { color: #b45309; font-size: .75rem; }
        .adv-over { color: #b91c1c; font-weight: 600; }
    </style>

    <div style="overflow-x: auto">
        <table class="adv-table">
            <thead>
                <tr>
                    <th>Subject</th>
                    <th>Units</th>
                    <th>Year / term</th>
                    <th>Section and schedule</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php $locked = $row['unmet'] !== ''; @endphp
                    <tr wire:key="advise-{{ $row['id'] }}"
                        @class(['adv-row' => ! $locked, 'adv-chosen' => $row['chosen'], 'adv-locked' => $locked])
                        @unless ($locked) wire:click="mountAction('chooseSection', { subject: {{ $row['id'] }} })" @endunless>
                        <td>
                            <strong>{{ $row['code'] }}</strong> - {{ $row['name'] }}
                            @if ($locked)
                                <div class="adv-warn">Needs {{ $row['unmet'] }}</div>
                            @endif
                        </td>
                        <td>{{ number_format($row['units'], 1) }}</td>
                        <td class="adv-muted">{{ $row['year'] }}</td>
                        <td>
                            @if ($row['chosen'] && $row['section'])
                                <strong>{{ $row['section'] }}</strong>
                                <div class="adv-muted">{{ $row['schedule'] }}</div>
                            @elseif ($row['chosen'])
                                @if ($schedulesRequired)
                                    <span class="adv-warn">Choose the section</span>
                                @else
                                    <span class="adv-muted">Section assigned on enrolling</span>
                                @endif
                            @elseif (! $locked)
                                <span class="adv-muted">{{ $row['sections'] }} {{ $row['sections'] === 1 ? 'section offers' : 'sections offer' }} it · click to choose</span>
                            @endif
                        </td>
                        <td style="white-space: nowrap; text-align: right">
                            @if ($row['chosen'])
                                <x-filament::link tag="button" size="sm" color="danger" wire:click.stop="removeAdvisedSubject({{ $row['id'] }})">Remove</x-filament::link>
                            @elseif (! $locked)
                                <x-filament::link tag="button" size="sm">Choose section</x-filament::link>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="adv-muted">Choose the student, school year / semester and curriculum to list the subjects.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @php $text = 'Total: '.number_format($units, 1).' units'.($max !== null ? ' of the maximum '.number_format($max, 1).' units' : ''); @endphp
    <p @class(['adv-muted' => ! ($max !== null && $units > $max), 'adv-over' => $max !== null && $units > $max]) style="margin-top: .5rem">
        {{ $text }}@if ($max !== null && $units > $max) — over the maximum load. Remove subjects to enroll.@endif
    </p>
</x-dynamic-component>
