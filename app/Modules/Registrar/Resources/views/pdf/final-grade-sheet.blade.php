{{--
    Grades > Grade Sheets Final Report > Print: the faculty portal's Grade Sheet (faculty::final-grade-sheet), with the
    school's logo in the header. Data from GradeSheetService::finalReport().
--}}
@php
    $first = $schedules->first();
    $instructorName = $schedules->pluck('instructor')->filter()->first()?->full_name ?? $instructor;
    $days = $schedules->map(fn ($class) => \App\Modules\Registrar\Models\ClassSchedule::formatDays($class->days ?? []))->filter()->unique()->implode(' / ');
    $times = $schedules->filter(fn ($class) => $class->time_from)
        ->map(fn ($class) => \App\Modules\Registrar\Models\ClassSchedule::formatTime($class->time_from).' - '.\App\Modules\Registrar\Models\ClassSchedule::formatTime($class->time_to))->unique()->implode(' / ');
    $address = collect([$school['address'] ?? null, $school['contact'] ?? null])->filter()->implode(' · ');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Grade Sheet - {{ $school['name'] }}</title>
    <style>
        @page { margin: 24pt 28pt; }
        body { margin: 0; color: #171717; font: 9pt/1.3 'DejaVu Sans', sans-serif; }
        table { width: 100%; border-collapse: collapse; }
        .title { margin-bottom: 6pt; }
        .title td { vertical-align: middle; text-align: center; }
        .title .logo { width: 70pt; }
        .title .logo img { height: 40pt; width: auto; }
        .title p { margin: 0 0 2pt; font-size: 8.5pt; }
        .title .school { font-size: 11pt; font-weight: bold; text-transform: uppercase; letter-spacing: .4pt; }
        .title h1 { margin: 2pt 0 0; font-size: 14pt; letter-spacing: .8pt; text-transform: uppercase; }
        .metadata { margin-bottom: 9pt; }
        .metadata td, .metadata th { padding: 2pt 4pt; text-align: left; vertical-align: bottom; }
        .metadata th { width: 14%; }
        .metadata th.schedule-label { width: 7%; }
        .metadata th.term-label { width: 9%; }
        .metadata .course-value { width: 30%; }
        .metadata .schedule-value { width: 16%; }
        .metadata .term-value { width: 19%; }
        .metadata .value { border-bottom: .6pt solid #444; }
        .metadata .gap { width: 2.5%; }
        .sheet-body { position: relative; min-height: 346pt; }
        .roster { width: 74.5%; table-layout: fixed; }
        .roster thead { display: table-header-group; }
        .roster th, .roster td { border: .6pt solid #444; padding: 1.5pt 4pt; overflow-wrap: break-word; }
        .roster th { font-size: 8pt; color: #233f62; background: #eff3f7; text-transform: uppercase; }
        .roster tr { page-break-inside: avoid; }
        .roster .number { width: 5%; text-align: center; }
        .roster .name { width: 37%; text-align: left; }
        .roster .score { text-align: center; }
        .roster .final { font-weight: bold; }
        .roster .failed { color: #a11e24; }
        .roster .end { padding: 4pt; text-align: center; text-transform: uppercase; font-size: 8pt; letter-spacing: .45pt; }
        .sidebar { display: block; position: absolute; top: 0; right: 0; width: 23%; }
        .box { margin-bottom: 9pt; border: .6pt solid #777; padding: 5pt 7pt; }
        .box h2 { margin: 0 0 3pt; font-size: 9pt; }
        .legend td, .legend th { padding: .4pt 0; text-align: left; font-size: 8pt; }
        .legend th { width: 32%; font-weight: normal; }
        .legend .equals { width: 14%; }
        .signatures td { text-align: center; vertical-align: bottom; font-size: 7.3pt; }
        .signatures .line { border-bottom: .6pt solid #444; height: 13pt; }
        .signatures .space { width: 7%; }
        .signatures .date { width: 25%; }
        .signatures .sign-name { height: 10pt; vertical-align: top; }
        footer { display: block; page-break-inside: avoid; padding-top: 6pt; font-size: 8pt; }
        .received td { text-align: center; width: 42%; vertical-align: bottom; }
        .received .space { width: 16%; }
        .received .line { height: 16pt; border-bottom: .6pt solid #444; }
        .received-date { margin: 4pt 0 0; }
        .date-line { display: inline-block; width: 95pt; border-bottom: .6pt solid #444; }
    </style>
</head>
<body>
    <table class="title" aria-label="School">
        <tr>
            <td class="logo">
                @if ($school['logo'])
                    <img src="{{ $school['logo'] }}" alt="">
                @endif
            </td>
            <td>
                <p class="school">{{ $school['name'] }}</p>
                @if ($address !== '')
                    <p>{{ $address }}</p>
                @endif
                <h1>Grade Sheet</h1>
            </td>
            <td class="logo"></td>
        </tr>
    </table>

    <table class="metadata" aria-label="Class details">
        <tr>
            <th scope="row">Course Cat. No.</th><td class="value course-value">{{ $subject->code }}</td><td class="gap"></td>
            <th scope="row" class="schedule-label">Section</th><td class="value schedule-value">{{ $section->name }}</td><td class="gap"></td>
            <th scope="row" class="term-label">Semester</th><td class="value term-value">{{ $term->type->getLabel() }}</td>
        </tr>
        <tr>
            <th scope="row">Course Title</th><td class="value">{{ $subject->name }}</td><td></td>
            <th scope="row">Days</th><td class="value">{{ $days }}</td><td></td>
            <th scope="row">S.Y.</th><td class="value">{{ $term->schoolYear->name }}</td>
        </tr>
        <tr>
            <th scope="row">Units</th><td class="value">{{ $subject->units }}</td><td></td>
            <th scope="row">Time</th><td class="value">{{ $times }}</td><td></td>
            @if ($first?->subject_term)
                <th scope="row">Term</th><td class="value">{{ $first->subject_term->getLabel() }}</td>
            @else
                <td></td><td></td>
            @endif
        </tr>
    </table>

    <div class="sheet-body">
        <aside class="sidebar">
            <div class="box">
                <h2>Grade Equivalent</h2>
                <table class="legend">
                    @foreach ($equivalents as [$grade, $equivalent])
                        <tr><th scope="row">{{ $grade }}</th><td class="equals">=</td><td>{{ $equivalent }}</td></tr>
                    @endforeach
                </table>
            </div>
            <div class="box">
                <h2>Signatures</h2>
                <table class="signatures">
                    @foreach ([['Instructor', $instructorName], ['Chairperson', ''], [$sign['head_title'], $sign['head_name']]] as [$role, $name])
                        <tr><td class="line"></td><td class="space"></td><td class="line date"></td></tr>
                        <tr><td>{{ $role }}</td><td></td><td>Date</td></tr>
                        <tr><td class="sign-name">{{ mb_strtoupper($name ?? '') }}</td><td></td><td></td></tr>
                    @endforeach
                </table>
            </div>
        </aside>

        <table class="roster" aria-label="Class grades">
            <thead>
                <tr>
                    <th class="number" scope="col">No.</th>
                    <th class="name" scope="col">Student's Name</th>
                    @foreach ($periods as $label)
                        <th class="score" scope="col">{{ $label }}</th>
                    @endforeach
                    <th class="score" scope="col">Final Grade</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($roster as $line)
                    <tr @class(['failed' => $line->remark === \App\Modules\Registrar\Enums\SubjectRemark::Failed])>
                        <td class="number">{{ $loop->iteration }}.</td>
                        <td>{{ mb_strtoupper($line->enrollment->student->full_name) }}</td>
                        @foreach ($periods as $key => $label)
                            <td class="score">{{ $line->gradeFor($key)?->grade }}</td>
                        @endforeach
                        <td class="score final">{{ $line->final_grade ?? $line->remark?->getLabel() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($periods) + 3 }}">No students in this class.</td></tr>
                @endforelse
                <tr><td class="end" colspan="{{ count($periods) + 3 }}">Nothing follows</td></tr>
            </tbody>
        </table>
    </div>

    <footer>
        <div>Received</div>
        <table class="received">
            <tr>
                <td class="line">{{ mb_strtoupper($sign['registrar_name']) }}</td><td class="space"></td>
                <td class="line">{{ mb_strtoupper($instructorName ?? '') }}</td>
            </tr>
            <tr><td>Registrar</td><td></td><td>Printed Name of Instructor</td></tr>
        </table>
        <p class="received-date">Date Received <span class="date-line">&nbsp;</span></p>
    </footer>
</body>
</html>
