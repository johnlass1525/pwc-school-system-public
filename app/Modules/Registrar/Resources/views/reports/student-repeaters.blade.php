<div>
    @if ($term === null)
        <p class="text-sm text-gray-500 dark:text-gray-400">Choose a school year and semester to list repeating students.</p>
    @elseif ($rows === [])
        <p class="text-sm text-gray-500 dark:text-gray-400">No repeating students for {{ $term->name }}.</p>
    @else
        <p class="mb-3 text-sm font-medium">{{ count($rows) }} {{ \Illuminate\Support\Str::plural('repeating student', count($rows)) }}</p>

        <style>
            .repeater-report { overflow-x: auto; }
            .repeater-report .fi-ta-header-cell,
            .repeater-report .fi-ta-cell { padding: .55rem .75rem; }
            .repeater-report .fi-ta-cell { font-size: .875rem; vertical-align: top; }
            .repeater-report .fi-ta-cell:last-child { white-space: normal; min-width: 12rem; }
        </style>

        <div class="repeater-report">
            <table class="fi-ta-table">
                <thead>
                    <tr>
                        <th class="fi-ta-header-cell" scope="col">Student ID</th>
                        <th class="fi-ta-header-cell" scope="col">Student name</th>
                        <th class="fi-ta-header-cell" scope="col">Course / strand</th>
                        <th class="fi-ta-header-cell" scope="col">Year level</th>
                        <th class="fi-ta-header-cell" scope="col">Repeated subjects</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="fi-ta-cell">{{ $row['student_no'] }}</td>
                            <td class="fi-ta-cell">
                                <x-filament::link :href="\App\Modules\Registrar\Filament\Pages\StudentRepeater::getUrl(['enrollment' => $row['enrollment']])">
                                    {{ $row['student'] }}
                                </x-filament::link>
                            </td>
                            <td class="fi-ta-cell">{{ $row['course'] ?? '—' }}</td>
                            <td class="fi-ta-cell">{{ $row['level'] }}</td>
                            <td class="fi-ta-cell">
                                @foreach ($row['subjects'] as $subject)
                                    <div>{{ $subject }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
