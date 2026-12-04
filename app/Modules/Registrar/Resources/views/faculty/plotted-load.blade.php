@include('registrar::reports.styles')

@if (empty($employee))
    <p class="rpt-muted">Choose the semester and the faculty member.</p>
@else
    <p style="margin-bottom: 8px;"><strong>{{ $employee->full_name }}</strong> ({{ $employee->employee_no }}) · {{ $term->name }} · {{ number_format($units, 1) }} units</p>
    @php
        $labels = \App\Modules\Registrar\Models\ClassSchedule::DAYS;
        $used = array_filter($days, fn ($classes) => $classes !== []);
    @endphp
    @if ($used === [])
        <p class="rpt-muted">No classes plotted for this semester.</p>
    @else
        <table class="rpt-table">
            <thead>
                <tr>
                    @foreach ($used as $day => $classes)
                        <th>{{ $labels[$day] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <tr>
                    @foreach ($used as $day => $classes)
                        <td style="vertical-align: top;">
                            @foreach ($classes as $class)
                                <div style="margin-bottom: 6px;">
                                    <strong>{{ \App\Modules\Registrar\Models\ClassSchedule::formatTime($class->time_from) }} - {{ \App\Modules\Registrar\Models\ClassSchedule::formatTime($class->time_to) }}</strong><br>
                                    {{ $class->subject->code }} · {{ $class->section->name }}<br>
                                    <span class="rpt-muted">{{ $class->room?->code ?? 'TBA' }}</span>
                                </div>
                            @endforeach
                        </td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    @endif
@endif
