@php
    $rows = $this->rows();
    $college = null;
@endphp

<x-filament-panels::page>
    <style>
        .ds-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .ds-table th { font-size: .72rem; font-weight: 700; text-transform: uppercase; text-align: center; padding: .4rem .45rem; border: 1px solid rgb(156 163 175 / .7); }
        .ds-table td { padding: .3rem .45rem; border: 1px solid rgb(156 163 175 / .45); }
        .ds-table tr.ds-college td { font-weight: 700; background: rgb(168 155 104 / .22); }
        .ds-muted { opacity: .65; font-size: .85rem; }
    </style>

    {{ $this->form }}

    @if ($rows !== null)
        <x-filament::section>
            <p class="ds-muted" style="margin-bottom: .5rem">{{ count($rows) }} {{ count($rows) === 1 ? 'student' : 'students' }}</p>
            <div style="overflow-x: auto">
                <table class="ds-table">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Student Name</th>
                            <th>Course / Major</th>
                            <th>Subjects Dropped</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @if ($row['college'] !== $college)
                                @php($college = $row['college'])
                                <tr class="ds-college"><td colspan="4">COLLEGE : {{ $college }}</td></tr>
                            @endif
                            <tr>
                                <td>{{ $row['student_no'] }}</td>
                                <td>{{ $row['name'] }}</td>
                                <td>{{ $row['course'] }}</td>
                                <td>{{ $row['subjects'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="ds-muted" style="text-align: center">No students dropped subjects for these criteria.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
