<div class="overflow-x-auto">
    @if ($selected)
        <table class="w-full text-left text-sm">
            <thead><tr class="border-b"><th class="p-2">Date and time</th><th class="p-2">Direction</th><th class="p-2">Source</th><th class="p-2">Reason</th><th class="p-2">Actions</th></tr></thead>
            <tbody>
            @forelse ($punches as $punch)
                <tr class="border-b">
                    <td class="p-2">{{ $punch['time']->format('M j, Y g:i:s A') }}</td>
                    <td class="p-2">{{ match ($punch['direction']) { 'in' => 'Time In', 'out' => 'Time Out', default => 'Unclassified' } }}</td>
                    <td class="p-2">{{ ucfirst($punch['source']) }}</td>
                    <td class="p-2">{{ $punch['reason'] ?: '—' }}</td>
                    <td class="p-2">
                        <x-filament::button size="sm" wire:click="mountAction('editPunch', @js(['key' => $punch['key']]))">Edit</x-filament::button>
                        <x-filament::button size="sm" color="danger" wire:click="mountAction('voidPunch', @js(['key' => $punch['key']]))">Void</x-filament::button>
                    </td>
                </tr>
            @empty
                <tr><td class="p-2" colspan="5">No punches for the selected day.</td></tr>
            @endforelse
            </tbody>
        </table>
    @else
        <p>Select Guard / Maintenance personnel to review punches.</p>
    @endif
</div>
