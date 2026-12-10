@extends('registrar::pdf.layout')

@section('title', 'Subject list')

@section('content')
    @include('registrar::pdf.partials.header')

    <div class="doc-title">List of existing subjects</div>

    <table class="info" style="margin-bottom: 6px;">
        <tr>
            <td>{{ $filters ? implode(' · ', $filters) : 'All subjects' }}</td>
            <td class="r">Total subjects: <span class="b">{{ number_format($subjects->count()) }}</span></td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th>Subject Code</th><th>Subject Name</th><th>Subject Category</th><th>Subject Group</th><th>Department</th>
                <th>Encoded By</th><th>Min Stud</th><th>Max Stud</th><th>Gender</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($subjects as $s)
                <tr>
                    <td>{{ $s->code }}</td>
                    <td>{{ $s->name }}</td>
                    <td>{{ $s->category }}</td>
                    <td>{{ $s->subject_group }}</td>
                    <td>{{ $s->department?->getLabel() }}</td>
                    <td>{{ $s->encoder?->name }}</td>
                    <td class="c">{{ $s->min_students }}</td>
                    <td class="c">{{ $s->max_students }}</td>
                    <td>{{ $s->gender?->getLabel() }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="c muted">No subjects match.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
