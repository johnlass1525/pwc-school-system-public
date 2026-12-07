@if ($student)
    <x-filament::section>
        <x-slot name="heading">{{ $student->full_name }} ({{ $student->student_no }})</x-slot>

        @if ($screen === \App\Modules\Faculty\Enums\FacultyPage::Transcript)
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">Unofficial academic record for faculty reference.</p>
        @elseif ($curriculum === null)
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">This student has no assigned curriculum.</p>
        @else
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">
                {{ $curriculum->name }} · {{ $totals['units_earned'] }} of {{ $totals['units_required'] }} required units earned
            </p>
        @endif

        <div class="space-y-6">
            @forelse ($terms as $term)
                <div>
                    <h3 class="mb-2 font-semibold">{{ $term['term'] ?? $term['label'] }}</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-b border-gray-200 dark:border-gray-700">
                                <tr>
                                    <th scope="col" class="px-2 py-2 text-left">Code</th>
                                    <th scope="col" class="px-2 py-2 text-left">Subject</th>
                                    <th scope="col" class="px-2 py-2 text-right">Units</th>
                                    <th scope="col" class="px-2 py-2 text-right">Grade</th>
                                    <th scope="col" class="px-2 py-2 text-left">Status</th>
                                    @if ($screen === \App\Modules\Faculty\Enums\FacultyPage::Checklist)
                                        <th scope="col" class="px-2 py-2 text-left">Missing requirements</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($term['rows'] as $row)
                                    <tr>
                                        <td class="px-2 py-2">{{ $row['code'] }}</td>
                                        <td class="px-2 py-2">{{ $row['name'] }}</td>
                                        <td class="px-2 py-2 text-right">{{ $row['units'] }}</td>
                                        <td class="px-2 py-2 text-right">{{ $row['final'] ?? $row['grade'] ?? '—' }}</td>
                                        <td class="px-2 py-2">{{ $row['remark'] ?? $row['status'] }}</td>
                                        @if ($screen === \App\Modules\Faculty\Enums\FacultyPage::Checklist)
                                            <td class="px-2 py-2">{{ $row['unmet'] ?: '—' }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-600 dark:text-gray-300">No academic records to display.</p>
            @endforelse
        </div>
    </x-filament::section>
@endif
