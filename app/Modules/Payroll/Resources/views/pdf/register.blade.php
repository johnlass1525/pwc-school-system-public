@extends('registrar::pdf.layout')
@section('title', 'Payroll register')
@section('content')
    @php $m = fn ($v) => number_format((float) $v, 2); $cols = ['basic' => 'Basic', 'absence_deduction' => 'Late/Abs.', 'earnings' => 'Other income', 'gross' => 'Gross', 'sss_ee' => 'SSS', 'philhealth_ee' => 'PhilHealth', 'pagibig_ee' => 'Pag-IBIG', 'peraa_ee' => 'PERAA', 'withholding_tax' => 'Tax', 'other_deductions' => 'Other ded.', 'net' => 'Net pay'];
        $cols = array_filter($cols, fn ($label, $key) => in_array($key, ['basic', 'gross', 'net'], true) || $lines->contains(fn ($line) => (float) $line->{$key} != 0), ARRAY_FILTER_USE_BOTH); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Payroll register</div>
    <p class="c">{{ $run->label }} · Pay date {{ $run->pay_date->format('F j, Y') }} · {{ $run->isPosted() ? 'Posted' : 'DRAFT' }}</p>
    <table class="grid">
        <thead><tr><th>#</th><th>Employee</th>@foreach ($cols as $label)<th class="r">{{ $label }}</th>@endforeach<th>Signature</th></tr></thead>
        <tbody>
            @foreach ($lines as $line)
                <tr><td>{{ $loop->iteration }}</td><td>{{ $line->employee->full_name }}<br><span class="muted">{{ $line->employee->employee_no }}</span></td>
                    @foreach ($cols as $col => $label)<td class="r{{ $col === 'net' ? ' b' : '' }}">{{ $m($line->$col) }}</td>@endforeach<td style="width: 70px;"></td></tr>
            @endforeach
            <tr class="b"><td></td><td>TOTAL ({{ $lines->count() }})</td>@foreach ($cols as $col => $label)<td class="r">{{ $m($lines->sum($col)) }}</td>@endforeach<td></td></tr>
        </tbody>
    </table>
    <p class="muted">Employer share: SSS {{ $m($lines->sum('sss_er')) }}, EC {{ $m($lines->sum('sss_ec')) }}, PhilHealth {{ $m($lines->sum('philhealth_er')) }}, Pag-IBIG {{ $m($lines->sum('pagibig_er')) }}, PERAA {{ $m($lines->sum('peraa_er')) }}.</p>
    <table style="width: 100%; margin-top: 30px;"><tr>
        <td style="width: 33%;">Prepared by:<br><br><br><b>{{ mb_strtoupper(auth()->user()?->name ?? '') }}</b><br><span class="muted">Payroll</span></td>
        <td style="width: 33%;">Checked by:<br><br><br>______________________________<br><span class="muted">Accounting</span></td>
        <td style="width: 33%;">Approved by:<br><br><br>______________________________</td>
    </tr></table>
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos.</div>
@endsection
