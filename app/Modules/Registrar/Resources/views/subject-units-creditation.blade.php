<x-filament-panels::page>
    <style>
        .uc-profile { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1.5rem; font-size: .875rem; margin: 0; }
        .uc-profile dt { opacity: .75; }
        .uc-profile dd { font-weight: 700; margin: 0; }
    </style>

    {{ $this->form }}

    @if ($student = $this->student())
        <x-filament::section>
            <dl class="uc-profile">
                <dt>Student name</dt>
                <dd>{{ mb_strtoupper(collect([$student->first_name, $student->middle_name, $student->last_name, $student->suffix])->filter()->implode(' ')) }}</dd>
                <dt>Course/Major (curriculum year)</dt>
                <dd>{{ $student->curriculum?->program_title ?? '-' }}@if ($student->curriculum?->curriculum_year) ({{ $student->curriculum->curriculum_year }})@endif</dd>
                <dt>Entry status</dt><dd>{{ $student->entry_status?->getLabel() ?? '-' }}</dd>
                <dt>Last school attended</dt><dd>{{ $student->last_school ?? '-' }}</dd>
            </dl>
        </x-filament::section>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
