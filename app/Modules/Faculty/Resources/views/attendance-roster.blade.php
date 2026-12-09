<div class="faculty-attendance-roster">
    <table class="fi-ta-table" aria-label="Class attendance roster">
        <thead>
            <tr>
                <th scope="col" class="fi-ta-header-cell">Student Name</th>
                <th scope="col" class="fi-ta-header-cell faculty-attendance-status">Attendance Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($students as $subjectId => $name)
                <tr class="fi-ta-row" wire:key="attendance-student-{{ $subjectId }}">
                    <th scope="row">{{ $name }}</th>
                    <td>{{ $getChildSchema("student-{$subjectId}") }}</td>
                </tr>
            @empty
                <tr><td colspan="2">No enrolled students in this class.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
