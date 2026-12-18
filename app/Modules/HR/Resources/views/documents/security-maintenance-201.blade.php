<div style="font: 13px/1.5 DejaVu Sans, sans-serif; color: #20252b; padding: 16px">
    <p>{{ app(\App\Support\SchoolTheme::class)->name() }}</p>
    <h1 style="font-size: 20px; margin-bottom: 4px">Security &amp; Maintenance Personnel 201 File</h1>
    @if ($photo)
        <img src="{{ $photo['src'] }}" width="{{ $photo['width'] }}" height="{{ $photo['height'] }}"
            alt="" style="float: right; margin: 0 0 12px 12px">
    @endif
    <h2 style="font-size: 16px">{{ $person->full_name }}</h2>
    <p>{{ $person->designation->getLabel() }} · {{ $person->personnel_no }}</p>
    <table style="width: 100%; border-collapse: collapse; clear: both">
        <tbody>
            @foreach ([
                'Status' => $person->is_active && ! $person->trashed() ? 'Active' : 'Inactive',
                'Sex' => $person->sex->getLabel(),
                'Birth date' => $person->birthdate?->format('M j, Y'),
                'Date hired' => $person->date_hired?->format('M j, Y'),
                'Date separated' => $person->date_separated?->format('M j, Y'),
                'Address' => $person->address,
                'Contact number' => $person->contact_no,
                'Email' => $person->email,
                'Emergency contact' => $person->emergency_contact_name,
                'Emergency contact number' => $person->emergency_contact_no,
            ] as $label => $value)
                <tr>
                    <th style="text-align: left; width: 33%; border-bottom: 1px solid #ddd; padding: 5px">{{ $label }}</th>
                    <td style="border-bottom: 1px solid #ddd; padding: 5px">{{ $value ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
