@use(App\Modules\Faculty\Models\FacultyAttendance)
@use(App\Modules\Students\Enums\StudentPortalPage)

@php($peso = fn ($value) => '₱'.number_format((float) $value, 2))

@switch($screen)
    @case(StudentPortalPage::Enrollment)
        <dl class="portal-facts">
            <div><dt>Status</dt><dd>{{ $enrollment->status->getLabel() }}</dd></div>
            @if ($enrollment->program) <div><dt>Program</dt><dd>{{ $enrollment->program->name }}</dd></div> @endif
            <div><dt>Year / Grade</dt><dd>{{ $enrollment->gradeLevel->name }}</dd></div>
            <div><dt>Section</dt><dd>{{ $enrollment->section?->name ?? 'Pending assignment' }}</dd></div>
            @if ($enrollment->enrolled_at) <div><dt>Date enrolled</dt><dd>{{ $enrollment->enrolled_at->format('M j, Y') }}</dd></div> @endif
        </dl>
        <h2>Enrolled subjects</h2>
        <div class="portal-table"><table>
            <thead><tr><th scope="col">Code</th><th scope="col">Subject</th><th scope="col">Units</th></tr></thead>
            <tbody>
                @forelse ($subjects as $line)
                    <tr><td>{{ $line->subject->code }}</td><td>{{ $line->subject->name }}</td><td>{{ $line->unitsEnrolled() }}</td></tr>
                @empty
                    <tr><td colspan="3">No subjects are assigned to this enrollment.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @break

    @case(StudentPortalPage::Ledger)
        <dl class="portal-facts">
            <div><dt>Opening balance</dt><dd>{{ $peso($opening) }}</dd></div>
            <div><dt>Closing balance</dt><dd>{{ $peso($balance) }}</dd></div>
        </dl>
        <div class="portal-table"><table>
            <thead><tr><th scope="col">Date</th><th scope="col">Description</th><th scope="col">Debit</th><th scope="col">Credit</th><th scope="col">Balance</th></tr></thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr>
                        <td>{{ $entry['date']?->format('M j, Y') ?? '—' }}</td><td>{{ $entry['particulars'] }}</td>
                        <td class="money">{{ $peso($entry['debit']) }}</td><td class="money">{{ $peso($entry['credit']) }}</td>
                        <td class="money">{{ $peso($entry['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">There are no ledger entries for this enrollment.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @break

    @case(StudentPortalPage::PeriodicDues)
        @if ($dues === null)
            <p class="portal-meta">Your fees have not been assessed for this enrollment.</p>
        @else
            <div class="portal-table"><table>
                <thead><tr><th scope="col">Installment</th><th scope="col">Due date</th><th scope="col">Amount</th><th scope="col">Applied</th><th scope="col">Remaining</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach ($dues['rows'] as $due)
                        <tr>
                            <td>{{ $due['label'] }}</td><td>{{ $due['due_on']?->format('M j, Y') ?? '—' }}</td><td class="money">{{ $peso($due['amount']) }}</td>
                            <td class="money">{{ $peso($due['paid']) }}</td><td class="money">{{ $peso($due['remaining']) }}</td><td>{{ $due['status'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
        @break

    @case(StudentPortalPage::Checklist)
        @if ($checklist['curriculum'])
            <p>{{ $checklist['curriculum']->name }}</p>
            <dl class="portal-facts">
                <div><dt>Units earned</dt><dd>{{ $checklist['totals']['units_earned'] }} / {{ $checklist['totals']['units_required'] }}</dd></div>
                <div><dt>Subjects remaining</dt><dd>{{ $checklist['totals']['remaining'] }}</dd></div>
            </dl>
        @else
            <p class="portal-meta">You have no assigned curriculum.</p>
        @endif
        @php($terms = $checklist['others'] === [] ? $checklist['terms'] : [...$checklist['terms'], ['label' => 'Other subjects taken', 'rows' => $checklist['others']]])
        @foreach ($terms as $term)
            <h2>{{ $term['label'] }}</h2>
            <div class="portal-table"><table>
                <thead><tr><th scope="col">Code</th><th scope="col">Subject</th><th scope="col">Units</th><th scope="col">Grade</th><th scope="col">Status</th><th scope="col">Term taken</th></tr></thead>
                <tbody>
                    @foreach ($term['rows'] as $row)
                        <tr>
                            <td>{{ $row['code'] }}</td><td>{{ $row['name'] }} @if (filled($row['taken_as'] ?? null))<br><span class="portal-meta">Taken as {{ $row['taken_as'] }}</span>@endif</td>
                            <td>{{ $row['units'] }}</td><td>{{ $row['grade'] === null ? '—' : number_format((float) $row['grade'], 2) }}</td>
                            <td>{{ $row['status'] }}</td><td>{{ $row['term'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endforeach
        @break

    @case(StudentPortalPage::ClassAssignment)
        <div class="portal-table"><table>
            <thead><tr><th scope="col">Subject</th><th scope="col">Section</th><th scope="col">Schedule</th><th scope="col">Room</th><th scope="col">Instructor</th></tr></thead>
            <tbody>
                @forelse ($assignments as ['line' => $line, 'meetings' => $meetings])
                    @forelse ($meetings as $meeting)
                        <tr>
                            <td>{{ $line->subject->code }}<br>{{ $line->subject->name }}</td><td>{{ $line->section?->name ?? $enrollment->section?->name ?? '—' }}</td>
                            <td>{{ $meeting->schedule_text }}<br><span class="portal-meta">{{ $meeting->component->getLabel() }} @if ($meeting->subject_term) · {{ $meeting->subject_term->getLabel() }} @endif</span></td>
                            <td>{{ $meeting->room?->label ?? 'TBA' }}</td><td>{{ $meeting->instructor?->full_name ?? 'TBA' }}</td>
                        </tr>
                    @empty
                        <tr><td>{{ $line->subject->code }}<br>{{ $line->subject->name }}</td><td>{{ $line->section?->name ?? $enrollment->section?->name ?? '—' }}</td><td colspan="3">Schedule pending</td></tr>
                    @endforelse
                @empty
                    <tr><td colspan="5">There are no class assignments for this enrollment.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @break

    @case(StudentPortalPage::ClassAttendance)
        <div class="portal-table"><table>
            <thead><tr><th scope="col">Date</th><th scope="col">Subject</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse ($attendance as $mark)
                    <tr><td>{{ $mark->attendance_date->format('M j, Y') }}</td><td>{{ $mark->code }} · {{ $mark->name }}</td><td>{{ FacultyAttendance::STATUSES[$mark->status] ?? $mark->status }}</td></tr>
                @empty
                    <tr><td colspan="3">There is no recorded class attendance for this enrollment.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('students::portal.pagination', ['recordsPage' => $attendance])
        @break

    @case(StudentPortalPage::CampusAttendance)
        <div class="portal-table"><table>
            <thead><tr><th scope="col">Date</th><th scope="col">Time</th><th scope="col">Entry</th></tr></thead>
            <tbody>
                @forelse ($punches as $punch)
                    <tr><td>{{ $punch->work_date->format('M j, Y') }}</td><td>{{ $punch->punched_at->format('g:i A') }}</td><td>{{ $punch->directionLabel() }}</td></tr>
                @empty
                    <tr><td colspan="3">There are no campus attendance records for your account.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @include('students::portal.pagination', ['recordsPage' => $punches])
        @break

    @case(StudentPortalPage::Awards)
    @case(StudentPortalPage::Fieldwork)
        <div class="portal-table"><table>
            <thead><tr><th scope="col">{{ $screen === StudentPortalPage::Fieldwork ? 'Placement' : 'Achievement' }}</th><th scope="col">Date</th><th scope="col">Subject</th><th scope="col">Details</th></tr></thead>
            <tbody>
                @forelse ($records as $record)
                    <tr>
                        <td>{{ $record->title }}</td><td>{{ $record->recorded_on->format('M j, Y') }} @if ($record->ends_on)– {{ $record->ends_on->format('M j, Y') }}@endif</td>
                        <td>{{ $record->classSchedule?->subject?->code ?? '—' }}</td><td class="portal-note">{{ $record->details }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">There are no records on file.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @break

    @case(StudentPortalPage::Grades)
        @if (! $hasGrades) <p class="portal-meta">The Registrar has not released any grades for this enrollment yet.</p> @endif
        <div class="portal-table"><table>
            <thead><tr>
                <th scope="col">Subject</th>
                @foreach ($periods as $label) <th scope="col">{{ $label }}</th> @endforeach
                <th scope="col">Final Grade</th><th scope="col">Remarks</th>
            </tr></thead>
            <tbody>
                @forelse ($grades as $row)
                    <tr>
                        <td>{{ $row['subject']->code }}<br>{{ $row['subject']->name }}</td>
                        @foreach ($periods as $period => $label) <td>{{ isset($row['periods'][$period]) ? number_format($row['periods'][$period], 2) : '—' }}</td> @endforeach
                        <td>{{ $row['final'] === null ? '—' : number_format($row['final'], 2) }}</td><td>{{ $row['remark']?->getLabel() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($periods) + 3 }}">There are no subjects to show for this enrollment.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @break
@endswitch
