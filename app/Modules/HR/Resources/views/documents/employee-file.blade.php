@use(App\Modules\HR\Services\EmployeeDropdownOptions)

@php
    $date = fn ($value) => $value?->format('M j, Y');
    $line = fn ($values) => collect($values)->filter(fn ($value) => filled($value))->join("\n");
    $parent = fn ($name, $status) => filled($name) && filled($status) ? $name.' ('.$status.')' : ($name ?? $status);
    $fullName = collect([$employee->salutation, $employee->first_name, $employee->middle_name, $employee->last_name, $employee->suffix])->filter()->join(' ');
    $appointment = collect([$employee->college, $employee->department?->name])->filter()->unique()->join(' / ');
    $details = $fullFile ? ($employee->personnel_details ?? []) : [];
    $address = $details['address'] ?? [];
    $emergency = $details['emergency'] ?? [];
@endphp

<article class="efile" aria-label="Personnel Data 201 File">
    <header class="efile-heading">
        <div class="efile-school">{{ $school['name'] ?: $school['system_name'] }}</div>
        @if (filled($school['address']))
            <div>{{ $school['address'] }}</div>
        @endif
        <h2 class="efile-title">Personnel Data 201 File</h2>
    </header>

    <table class="efile-identity" role="presentation">
        <tbody>
            <tr>
                <td class="efile-identity-text">
                    <div class="efile-name">{{ $employee->full_name }}</div>
                    <div>Employee ID {{ $employee->employee_no }}</div>
                    @if ($employee->security_maintenance_type)
                        <div>{{ $employee->security_maintenance_type->getLabel() }}</div>
                    @endif
                    @if ($employee->position)
                        <div>{{ $employee->position->title }}</div>
                    @endif
                    @if ($appointment)
                        <div>{{ $appointment }}</div>
                    @endif
                    <div class="efile-identity-dates">
                        <div>Date hired {{ $date($employee->date_hired) ?? '-' }}</div>
                        <div>Length of service {{ $employee->length_of_service ?? '-' }}</div>
                    </div>
                </td>
                <td class="efile-identity-photo">
                    @if ($photo)
                        <img class="efile-photo" src="{{ $photo['src'] }}" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" alt="Employee profile photo">
                    @else
                        No profile photo
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <h3 class="efile-section-title">Personal Data</h3>
    @include('hr::documents.employee-file-fields', ['rows' => [
        ['Name' => $fullName],
        ['Gender' => EmployeeDropdownOptions::label($employee, 'sex'), 'Birth date' => $date($employee->birthdate),
            'Age' => $employee->age, ...($fullFile ? ['Religion' => $employee->religion] : [])],
        ['Civil status' => EmployeeDropdownOptions::label($employee, 'civil_status'),
            ...($fullFile ? ['Place of birth' => $employee->place_of_birth] : [])],
        ...($fullFile ? [
            ['SSS number' => $employee->sss_no, 'TIN' => $employee->tin, 'PhilHealth' => $employee->philhealth_no, 'Pag-IBIG' => $employee->pagibig_no],
            ['Nationality' => $employee->nationality, 'Height (cm)' => $employee->height_cm, 'Weight (lb)' => $employee->weight_lbs,
                'Blood type' => EmployeeDropdownOptions::label($employee, 'blood_type')],
            ['Distinguishing marks' => $employee->distinguishing_marks, 'PERAA' => $employee->peraa_no],
            ["Father's name" => $parent($employee->father_name, EmployeeDropdownOptions::label($employee, 'father_is_living')),
                'Occupation' => $employee->father_occupation],
            ["Mother's name" => $parent($employee->mother_name, EmployeeDropdownOptions::label($employee, 'mother_is_living')),
                'Occupation' => $employee->mother_occupation],
        ] : []),
    ]])

    <h3 class="efile-section-title">Contact Information</h3>
    <div class="efile-field-label">Permanent address</div>
    @include('hr::documents.employee-file-fields', ['rows' => [
        ['Street address' => $employee->address, ...($fullFile ? ['Barangay' => $address['barangay'] ?? null] : [])],
        ...($fullFile ? [
            ['City / municipality' => $address['city'] ?? null, 'State / province' => $address['province'] ?? null,
                'Country' => $address['country'] ?? null, 'Postal code' => $address['postal_code'] ?? null],
        ] : []),
        ['Email address' => $employee->email, 'Contact numbers' => $employee->contact_no],
    ]])

    @if ($fullFile)
        @include('hr::documents.employee-file-table', [
            'heading' => 'Emergency Contact Information',
            'columns' => ['Name / address' => 37, 'Relationship' => 15, 'Mobile / primary phone' => 18, 'Home phone' => 15, 'Office phone' => 15],
            'rows' => [[
                $line([$employee->emergency_contact_name, $emergency['address'] ?? null]),
                $emergency['relationship'] ?? null, $employee->emergency_contact_no,
                $emergency['home_phone'] ?? null, $emergency['office_phone'] ?? null,
            ]],
        ])

        @include('hr::documents.employee-file-table', [
            'heading' => 'Previous Employers',
            'columns' => ['Employer / address' => 39, 'Position / office / department' => 37, 'Inclusive dates' => 24],
            'rows' => $employee->previousEmployments->sortByDesc('started_on')->map(fn ($job) => [
                $line([$job->company_name, $job->address, $job->phone_number]),
                $line([$job->position, $job->office_department]),
                filled($job->started_on) || filled($job->ended_on)
                    ? ($date($job->started_on) ?? '-').' - '.($date($job->ended_on) ?? '-') : null,
            ]),
            'empty' => 'No previous employers on file.',
        ])

        @include('hr::documents.employee-file-table', [
            'heading' => 'Educational Record',
            'columns' => ['Education' => 21, 'School' => 35, 'Degree' => 27, 'Honors / awards' => 17],
            'rows' => $employee->educationRecords->sortByDesc('year_graduated')->map(fn ($record) => [
                $line([$record->education_level, $record->year_started || $record->year_ended
                    ? ($record->year_started ?? '-').' - '.($record->year_ended ?? '-') : null]),
                $line([$record->school_name, $record->school_address, $record->year_graduated
                    ? 'Graduated '.($date($record->graduated_on) ?? $record->year_graduated) : null]),
                $line([$record->degree_program, $record->major]), $record->honors_awards,
            ]),
            'empty' => 'No education records on file.',
        ])

        @php
            $skills = collect($details['skills'] ?? []);
            $languages = collect($details['languages'] ?? []);
            $paired = max($skills->count(), $languages->count()) <= 6;
            $competencies = [
                [
                    'heading' => 'Skills',
                    'columns' => ['Skill' => 52, 'Years of use' => 24, 'Level' => 24],
                    'rows' => $skills->map(fn ($skill) => [$skill['name'], $skill['years'] ?? null, $skill['level'] ?? null]),
                    'empty' => 'No skills on file.',
                ],
                [
                    'heading' => 'Languages',
                    'columns' => ['Language' => 25, 'Speak' => 13, 'Read' => 13, 'Write' => 13, 'All' => 10, 'Fluency' => 26],
                    'rows' => $languages->map(fn ($language) => [
                        $language['name'], empty($language['speak']) ? null : 'Yes', empty($language['read']) ? null : 'Yes',
                        empty($language['write']) ? null : 'Yes',
                        ! empty($language['speak']) && ! empty($language['read']) && ! empty($language['write']) ? 'Yes' : null,
                        $language['fluency'] ?? null,
                    ]),
                    'empty' => 'No languages on file.',
                ],
            ];
        @endphp
        @if ($paired)
            <table class="efile-paired" role="presentation"><tbody><tr>
        @endif
        @foreach ($competencies as $table)
            @if ($paired)<td>@endif
            @include('hr::documents.employee-file-table', $table)
            @if ($paired)</td>@endif
        @endforeach
        @if ($paired)
            </tr></tbody></table>
        @endif
    @endif

    @if ($printed ?? false)
        <div class="efile-printed">Date and time printed {{ now()->format('M j, Y g:i A') }}</div>
    @endif
</article>
