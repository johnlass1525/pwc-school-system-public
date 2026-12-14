{{-- Admission > Courses Fees: estimated assessment of a course for a year level and semester (old system's Course Fee). --}}
@php $m = fn (float $v) => number_format($v, 2); $u = fn ($v) => number_format((float) $v, 1); @endphp
@if ($estimate)
<x-filament::section>
    <style>
        .cf-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .cf-table th { font-size: .72rem; font-weight: 700; padding: .3rem .45rem; border: 1px solid rgb(156 163 175 / .6); text-transform: uppercase; }
        .cf-table td { padding: .3rem .45rem; border: 1px solid rgb(156 163 175 / .45); }
        .cf-r { text-align: right; white-space: nowrap; }
        .cf-c { text-align: center; }
        .cf-off td:not(:first-child) { opacity: .45; text-decoration: line-through; }
        .cf-muted { opacity: .65; font-size: .75rem; }
        @media print { .fi-sidebar, .fi-topbar, .fi-header, .fi-sc-actions, .fi-fo-field, .cf-noprint { display: none !important; } }
    </style>
    <div style="display:flex; justify-content:space-between; align-items:flex-end; gap:1rem; margin-bottom:.5rem">
        <div>
            <div style="font-weight:700; text-decoration:underline">{{ $estimate['heading'] }}</div>
            <div class="cf-muted">{{ $estimate['course'] }} · {{ $estimate['old'] ? 'Old student' : 'New student' }}</div>
        </div>
        <x-filament::button class="cf-noprint" size="sm" color="gray" icon="heroicon-o-printer" x-on:click="window.print()">Print</x-filament::button>
    </div>
    <div style="overflow-x:auto">
        <table class="cf-table">
            <thead>
                <tr>
                    <th>Select</th><th>Subject code</th><th>Subject title</th><th>Lec. units</th><th>Lab. units</th>
                    <th>Subject fee</th><th>Hands on/ lab fee</th><th>Total subject fee</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($estimate['subjects'] as $subject)
                    @php $off = in_array($subject->id, $estimate['unticked'], true); $fee = $estimate['fees'][$subject->id] ?? ['tuition' => 0, 'hands_on' => 0]; @endphp
                    <tr wire:key="cf-{{ $subject->id }}" @class(['cf-off' => $off])>
                        <td class="cf-c"><input type="checkbox" @checked(! $off) wire:click="toggleSubject({{ $subject->id }})" aria-label="Include {{ $subject->code }}"></td>
                        <td>{{ $subject->code }}</td>
                        <td>{{ $subject->name }}</td>
                        <td class="cf-r">{{ $u($subject->lec_units) }}</td>
                        <td class="cf-r">{{ $u($subject->lab_units) }}</td>
                        <td class="cf-r">{{ $off ? '-' : $m($fee['tuition']) }}</td>
                        <td class="cf-r">{{ $off ? '-' : $m($fee['hands_on']) }}</td>
                        <td class="cf-r">{{ $off ? '-' : $m($fee['tuition'] + $fee['hands_on']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="cf-muted">No subjects in the curriculum for this year level and semester.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div style="text-align:center; margin:.5rem 0">TOTAL LOAD UNITS : <strong style="font-size:1rem">{{ $u($estimate['units']) }}</strong></div>
    <div style="display:flex; gap:2.5rem; font-size:.85rem; align-items:baseline">
        <strong>TOTAL ASSESSMENT</strong>
        <span>Php <strong>{{ $m($estimate['total']) }}</strong></span>
        <span class="cf-muted">(total tuition + misc + other charges)</span>
    </div>
    <details class="cf-noprint" style="margin-top:.6rem; font-size:.8rem">
        <summary class="cf-muted" style="cursor:pointer">Fee breakdown</summary>
        <table class="cf-table" style="margin-top:.4rem; max-width:40rem">
            @foreach ($estimate['lines'] as $line)
                <tr><td>{{ $line['category']->getLabel() }}</td><td>{{ $line['description'] }}</td><td class="cf-r">{{ $m($line['amount']) }}</td></tr>
            @endforeach
        </table>
    </details>
</x-filament::section>
@endif
