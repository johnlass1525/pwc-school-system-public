{{-- Grade Sheets Verification > View grades: the class's grades for the sheet's period. --}}
@php($n = fn ($v) => $v === null ? '' : \App\Modules\Registrar\Services\GradingService::number((float) $v))
<div style="font-size: .875rem;">
    @if ($sheet->return_reason && $sheet->status === \App\Modules\Registrar\Enums\GradeSheetStatus::Returned)
        <p style="margin-bottom: .5rem; color: rgb(220 38 38);">Returned: {{ $sheet->return_reason }}</p>
    @endif
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 1px solid rgb(128 128 128 / .3);">
                <th style="text-align: left; padding: .3rem;">#</th>
                <th style="text-align: left; padding: .3rem;">Student</th>
                <th style="text-align: right; padding: .3rem;">Grade</th>
                <th style="text-align: right; padding: .3rem;">Final</th>
                <th style="text-align: left; padding: .3rem;">Remark</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $line)
                @php($grade = $line->grades->firstWhere('period', $sheet->period)?->grade)
                <tr style="border-bottom: 1px solid rgb(128 128 128 / .15);">
                    <td style="padding: .3rem;">{{ $loop->iteration }}</td>
                    <td style="padding: .3rem;">{{ $line->enrollment->student->full_name }} <span style="opacity: .6;">{{ $line->enrollment->student->student_no }}</span></td>
                    <td style="padding: .3rem; text-align: right; font-weight: 600; {{ $grade === null && $line->remark?->value !== 'incomplete' ? 'color: rgb(220 38 38);' : '' }}">
                        {{ $grade === null ? ($line->remark?->value === 'incomplete' ? 'INC' : 'none') : $n($grade) }}
                    </td>
                    <td style="padding: .3rem; text-align: right;">{{ $n($line->final_grade) }}</td>
                    <td style="padding: .3rem;">{{ $line->remark?->getLabel() }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="padding: .5rem; opacity: .7;">No enrolled students take this subject in this section.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
