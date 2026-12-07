{{--
    Grades > Grade Sheets: the faculty portal's "Student grade roster", with the grading period's grade typed on each
    row (data.grades.<enrollment subject id>) and saved together. $rows: EncodeGrades::$rows; $period: the period's label;
    $canEncode: the assigned instructor and an open sheet; $step: the grade input step; $note: the sheet's status.
--}}
<div class="faculty-grade-roster">
    <div class="fi-ta">
        <div class="fi-ta-ctn fi-ta-ctn-with-header">
            <div class="fi-ta-header">
                <div>
                    <h3 class="fi-ta-header-heading">Student grade roster</h3>
                    @if ($note !== '')
                        <p class="fi-ta-header-description">{{ $note }}</p>
                    @endif
                </div>
            </div>
            <div class="fi-ta-content-ctn">
                <div class="fi-ta-content">
                    <table class="fi-ta-table">
                        <thead>
                            <tr>
                                @foreach (['No.', 'Student ID', 'Student Name', 'Course', 'Year / Grade', 'Credit Earned', $period, 'Final Grade', 'Remarks'] as $heading)
                                    <th class="fi-ta-header-cell" @if (in_array($heading, ['Credit Earned', $period, 'Final Grade'], true)) style="text-align: end;" @endif>{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $id => $row)
                                <tr class="fi-ta-row @if ($loop->even) fi-striped @endif" wire:key="grade-row-{{ $id }}">
                                    <td class="fi-ta-cell"><div class="fi-ta-text">{{ $loop->iteration }}</div></td>
                                    <td class="fi-ta-cell"><div class="fi-ta-text">{{ $row['student_no'] }}</div></td>
                                    <td class="fi-ta-cell"><div class="fi-ta-text">{{ $row['name'] }}</div></td>
                                    <td class="fi-ta-cell"><div class="fi-ta-text">{{ $row['course'] ?? '—' }}</div></td>
                                    <td class="fi-ta-cell"><div class="fi-ta-text">{{ $row['level'] }}</div></td>
                                    <td class="fi-ta-cell"><div class="fi-ta-text" style="text-align: end;">{{ $row['credits'] ?? '—' }}</div></td>
                                    <td class="fi-ta-cell" style="width: 9rem;">
                                        <div class="fi-ta-text">
                                            <x-filament::input.wrapper :valid="! $errors->has('data.grades.'.$id)" :disabled="! $canEncode">
                                                <x-filament::input type="number" :step="$step" style="text-align: end;"
                                                    wire:model="data.grades.{{ $id }}" :disabled="! $canEncode"
                                                    aria-label="{{ $period }} grade of {{ $row['name'] }}" />
                                            </x-filament::input.wrapper>
                                            @error('data.grades.'.$id)
                                                <p class="fi-fo-field-wrp-error-message" style="color: var(--danger-600); font-size: .75rem;">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </td>
                                    <td class="fi-ta-cell"><div class="fi-ta-text" style="text-align: end;">{{ $row['final'] ?? '—' }}</div></td>
                                    <td class="fi-ta-cell">
                                        <div class="fi-ta-text">
                                            @if ($row['remark'])
                                                <x-filament::badge :color="$row['remark_color']">{{ $row['remark'] }}</x-filament::badge>
                                            @else
                                                —
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
