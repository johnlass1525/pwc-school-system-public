{{-- Registration: students already in the system with the typed name (StudentService::similarNames). --}}
@php
    use App\Modules\Students\Filament\Resources\Students\StudentResource;
@endphp
<div style="border: 1px solid rgb(245 158 11 / .55); background: rgb(245 158 11 / .08); border-radius: .5rem; padding: .6rem .75rem; font-size: .8125rem;">
    <div style="font-weight: 600; margin-bottom: .35rem;">
        Already in the system ({{ $matches->count() }}{{ $matches->count() >= 8 ? '+' : '' }}). Check before registering again:
    </div>
    <ul style="margin: 0; padding: 0; list-style: none;">
        @foreach ($matches as $student)
            <li style="display: flex; flex-wrap: wrap; gap: .25rem .75rem; align-items: baseline; padding: .3rem 0; border-top: 1px solid rgb(128 128 128 / .2);">
                <a href="{{ StudentResource::getUrl('view', ['record' => $student]) }}" target="_blank" rel="noopener"
                   style="font-weight: 600; text-decoration: underline; color: var(--primary-600, inherit);">
                    {{ $student->last_name }}, {{ $student->first_name }} {{ $student->middle_name }} {{ $student->suffix }}
                </a>
                <span>{{ $student->student_no }}</span>
                @if ($student->birthdate)
                    <span style="opacity: .75;">born {{ $student->birthdate->format('M j, Y') }}</span>
                @endif
                <span style="opacity: .75;">{{ $student->gradeLevel?->name }}{{ $student->program ? ' · '.$student->program->code : '' }}</span>
                <span style="opacity: .75;">{{ $student->status?->getLabel() }}</span>
            </li>
        @endforeach
    </ul>
    <div style="opacity: .7; margin-top: .3rem;">The name opens the student's record in a new tab. Type the first name to narrow the list.</div>
</div>
