<x-filament-panels::page>
    <style>
        .ed-status { font-size: 1rem; font-weight: 700; }
        .ed-profile { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1.5rem; font-size: .875rem; margin: 0; }
        .ed-profile dt { opacity: .75; }
        .ed-profile dd { font-weight: 700; margin: 0; }
    </style>

    {{ $this->form }}

    @if ($student)
        <x-filament::section>
            <p class="ed-status">{{ $found ? 'Entrance Data found.' : 'Entrance Data not found.' }}</p>
            <dl class="ed-profile" style="margin-top: .75rem">
                <dt>Student name</dt><dd>{{ $profile['name'] }}</dd>
                <dt>Year</dt><dd>{{ $profile['year'] ?? '-' }}</dd>
                <dt>Course/Major</dt><dd>{{ $profile['course'] ?? '-' }}</dd>
            </dl>
        </x-filament::section>

        {{ $this->entranceForm }}
    @endif
</x-filament-panels::page>
