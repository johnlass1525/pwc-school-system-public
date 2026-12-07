{{--
    Grades > Grade Modification: the student found by Proceed, as on the old system's screen: "Message set for this
    user" (the student's entry remarks, one message per line), then name, course / major and year.
--}}
@php
    $student = $enrollment->student;
    $messages = collect(preg_split('/\r\n|\r|\n/', (string) $student->entry_remarks))->map(fn ($line) => trim($line))->filter()->values();
    $name = collect([$student->last_name.',', $student->first_name, $student->middle_name, $student->suffix])->filter()->implode(' ');
    $course = $enrollment->program ? $enrollment->program->code.($enrollment->program->major ? ' - '.$enrollment->program->major : '') : null;
@endphp
<div style="display: grid; gap: .75rem; font-size: .875rem;">
    @if ($messages->isNotEmpty())
        <div role="note" style="background: #7678a8; color: #fff36b; border: 1px solid #3f3f6b; padding: .35rem .6rem; font-size: 1rem; line-height: 1.35;">
            <div>Message set for this user :</div>
            @foreach ($messages as $message)
                <div>{{ $loop->iteration }}. {{ $message }}</div>
            @endforeach
        </div>
    @endif
    <dl style="display: grid; grid-template-columns: max-content 1fr; gap: .35rem .5rem; margin: 0;">
        <dt>Student name :</dt><dd style="margin: 0; font-weight: 700;">{{ mb_strtoupper($name) }}</dd>
        <dt>Course/Major :</dt><dd style="margin: 0; font-weight: 700;">{{ $course ?? '—' }}</dd>
        <dt>Year :</dt><dd style="margin: 0; font-weight: 700;">{{ $enrollment->gradeLevel->name }}</dd>
    </dl>
</div>
