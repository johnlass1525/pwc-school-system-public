<x-filament-panels::page>
    <style>
        .ce-profile { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1.5rem; font-size: .875rem; margin: 0; }
        .ce-profile dt { opacity: .75; }
        .ce-profile dd { font-weight: 700; margin: 0; }
        .ce-note { font-size: .75rem; opacity: .75; font-weight: 400; }
    </style>

    {{ $this->form }}

    @if ($student = $this->student())
        <x-filament::section>
            <dl class="ce-profile">
                <dt>Student Name</dt>
                <dd>{{ mb_strtoupper(collect([$student->first_name, $student->middle_name, $student->last_name, $student->suffix])->filter()->implode(' ')) }}</dd>
                <dt>Course/Major (curriculum year)</dt>
                <dd>
                    {{ $student->curriculum?->program_title ?? '-' }}@if ($student->curriculum?->curriculum_year) ({{ $student->curriculum->curriculum_year }})@endif
                    <div class="ce-note">To edit the course or curriculum, edit the student's information.</div>
                </dd>
            </dl>
        </x-filament::section>

        {{ $this->entryForm }}

        {{ $this->table }}
    @endif
</x-filament-panels::page>
