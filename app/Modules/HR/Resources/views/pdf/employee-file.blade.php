@extends('registrar::pdf.layout')

@use(App\Modules\HR\Services\EmployeeDropdownOptions)

@section('title', 'Employee 201 File')

@push('styles')
@php($theme = app(\App\Support\SchoolTheme::class))
<style>
    @page { margin: 34px 42px 52px; }
    body { margin: 0; font-size: 12px; color: #29262a; }
    .header { border-bottom-color: {{ $theme->shade(800, '#6d263b') }}; margin-bottom: 12px; }
    .school { color: {{ $theme->shade(800, '#6d263b') }}; }
    .doc-title { margin: 0 0 10px; font-size: 16px; }
    .employee { margin-bottom: 10px; border: 1px solid #d7ccd0; background: #f8f4f5; }
    .employee td { padding: 9px 12px; vertical-align: middle; }
    .employee-name { font-size: 17px; font-weight: bold; margin-bottom: 4px; }
    .employee-photo { width: 100px; text-align: right; }
    .record-fields, .contract-history { table-layout: fixed; margin-bottom: 9px; }
    .record-fields { page-break-inside: avoid; }
    .section-heading { text-align: left; padding: 4px 7px; font-size: 10.5px; color: {{ $theme->shade(900, '#542135') }}; background: {{ $theme->shade(100, '#eee4e8') }}; }
    .record-fields td { width: 33.33%; padding: 4px 7px; vertical-align: top; border-bottom: 1px solid #ede6e8; }
    .field-label { font-size: 9px; color: #625a5e; line-height: 1.2; }
    .field-value { margin-top: 2px; line-height: 1.3; white-space: pre-line; overflow-wrap: break-word; }
    .section-title { margin: 0; page-break-after: avoid; }
    .notes { margin: 0 0 9px; padding: 0 7px; }
    .notes p { white-space: pre-line; overflow-wrap: break-word; margin: 5px 0 0; }
    .contract-history th.column { text-align: left; padding: 5px 6px; font-size: 9px; border-bottom: 1px solid #d7ccd0; }
    .contract-history td { padding: 5px 6px; vertical-align: top; font-size: 10.5px; overflow-wrap: break-word; border-bottom: 1px solid #ede6e8; }
    .footer { bottom: -29px; border-top: 1px solid #d7ccd0; padding-top: 4px; padding-right: 75px; }
</style>
@endpush

@section('content')
    @include('registrar::pdf.partials.header')

    <div class="footer">Confidential &middot; Employee {{ $employee->employee_no }} &middot; Printed {{ now()->format('M j, Y') }}</div>

    <h1 class="doc-title">Employee 201 File</h1>

    <table class="employee">
        <tr>
            <td>
                <div class="employee-name">{{ $employee->full_name }}</div>
                <div>Employee ID <strong>{{ $employee->employee_no }}</strong></div>
                @if ($employee->position)
                    <div class="muted">{{ $employee->position->title }}@if ($employee->department) &middot; {{ $employee->department->name }}@endif</div>
                @endif
            </td>
            @if ($photo)
                <td class="employee-photo">
                    <img src="{{ $photo['src'] }}" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}" alt="Profile photo">
                </td>
            @endif
        </tr>
    </table>

    @include('hr::pdf.partials.record-fields', ['heading' => 'Personal and contact details', 'fields' => [
        'Salutation' => $employee->salutation,
        'First name' => $employee->first_name,
        'Middle name' => $employee->middle_name,
        'Last name' => $employee->last_name,
        'Suffix' => $employee->suffix,
        'Gender' => EmployeeDropdownOptions::label($employee, 'sex'),
        'Birth date' => $employee->birthdate?->format('M j, Y'),
        'Age' => $employee->age,
        'Civil status' => EmployeeDropdownOptions::label($employee, 'civil_status'),
        'Place of birth' => $employee->place_of_birth,
        'Nationality' => $employee->nationality,
        'Religion' => $employee->religion,
        'Contact numbers' => $employee->contact_no,
        'Email address' => $employee->email,
        'Address' => $employee->address,
        'Emergency contact' => $employee->emergency_contact_name,
        'Emergency contact number' => $employee->emergency_contact_no,
    ]])

    @include('hr::pdf.partials.record-fields', ['heading' => 'Current employment record', 'fields' => [
        'Category' => $employee->employment_category,
        'Position' => $employee->position?->title,
        'Employment status' => EmployeeDropdownOptions::label($employee, 'employment_type'),
        'Employment tenure' => EmployeeDropdownOptions::label($employee, 'employment_status'),
        'Date hired' => $employee->date_hired?->format('M j, Y'),
        'Length of service' => $employee->length_of_service,
        'College' => $employee->college,
        'Office / department' => $employee->department?->name,
        'Team' => $employee->team,
        'Current contract end' => $employee->currentContract ? ($employee->currentContract->ends_on?->format('M j, Y') ?? 'Open-ended') : null,
        'Date separated' => $employee->date_separated?->format('M j, Y'),
        'Time clock ID' => $employee->biometric_id,
    ]])

    @include('hr::pdf.partials.record-fields', ['heading' => 'Government and payroll identifiers', 'fields' => [
        'SSS number' => $employee->sss_no,
        'TIN' => $employee->tin,
        'PhilHealth number' => $employee->philhealth_no,
        'Pag-IBIG number' => $employee->pagibig_no,
        'PERAA number' => $employee->peraa_no,
        'Bank account number' => $employee->bank_account_no,
    ]])

    @include('hr::pdf.partials.record-fields', ['heading' => 'Family and physical details', 'fields' => [
        "Father's name" => $employee->father_name,
        "Father's occupation" => $employee->father_occupation,
        "Father's status" => EmployeeDropdownOptions::label($employee, 'father_is_living'),
        "Mother's name" => $employee->mother_name,
        "Mother's occupation" => $employee->mother_occupation,
        "Mother's status" => EmployeeDropdownOptions::label($employee, 'mother_is_living'),
        'Height (cm)' => $employee->height_cm,
        'Weight (lb)' => $employee->weight_lbs,
        'Blood type' => EmployeeDropdownOptions::label($employee, 'blood_type'),
    ]])

    @if (filled($employee->distinguishing_marks) || filled($employee->remarks))
        <h2 class="section-heading section-title">Distinguishing marks and remarks</h2>
        <div class="notes">
            @if (filled($employee->distinguishing_marks))
                <p><strong>Distinguishing marks</strong><br>{{ $employee->distinguishing_marks }}</p>
            @endif
            @if (filled($employee->remarks))
                <p><strong>Remarks</strong><br>{{ $employee->remarks }}</p>
            @endif
        </div>
    @endif

    <table class="contract-history">
        <colgroup>
            <col style="width: 15%"><col style="width: 15%"><col style="width: 25%">
            <col style="width: 17%"><col style="width: 12%"><col style="width: 16%">
        </colgroup>
        <thead>
            <tr><th colspan="6" class="section-heading">Contract history</th></tr>
            <tr>
                <th class="column">Start date</th>
                <th class="column">End date</th>
                <th class="column">Position</th>
                <th class="column">Tenure</th>
                <th class="column">Pay basis</th>
                <th class="column">Rate (PHP)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($employee->contracts->sortByDesc('starts_on') as $contract)
                <tr>
                    <td>{{ $contract->starts_on->format('M j, Y') }}</td>
                    <td>{{ $contract->ends_on?->format('M j, Y') ?? 'Open-ended' }}</td>
                    <td>{{ $contract->position?->title ?? '-' }}</td>
                    <td>{{ $contract->employment_status->getLabel() }}</td>
                    <td>{{ $contract->pay_basis->getLabel() }}</td>
                    <td>{{ number_format((float) $contract->rate, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No contracts on file.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
