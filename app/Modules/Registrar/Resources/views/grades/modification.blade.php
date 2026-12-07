{{-- Grades > Grade Modification: the enrollment's grades and the changes made to them. --}}
@php($n = fn ($v) => $v === null ? '' : \App\Modules\Registrar\Services\GradingService::number((float) $v))
<div style="display: grid; gap: 1rem; font-size: .875rem;">
    <div style="border: 1px solid rgb(128 128 128 / .25); border-radius: .75rem; padding: .75rem 1rem;">
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr style="border-bottom: 1px solid rgb(128 128 128 / .3); text-align: left;">
                    <th style="padding: .3rem;">Subject</th>
                    @foreach ($periods as $label)<th style="padding: .3rem; text-align: right;">{{ $label }}</th>@endforeach
                    <th style="padding: .3rem; text-align: right;">Final</th>
                    <th style="padding: .3rem;">Remark</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr style="border-bottom: 1px solid rgb(128 128 128 / .15);">
                        <td style="padding: .3rem;"><strong>{{ $line->subject->code }}</strong> {{ $line->subject->name }}</td>
                        @foreach ($periods as $key => $label)<td style="padding: .3rem; text-align: right;">{{ $n($line->grades->firstWhere('period', $key)?->grade) }}</td>@endforeach
                        <td style="padding: .3rem; text-align: right; font-weight: 600;">{{ $line->final_grade === null ? '' : number_format((float) $line->final_grade, $usesPoints ? 2 : 0) }}</td>
                        <td style="padding: .3rem;">{{ $line->remark?->getLabel() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="border: 1px solid rgb(128 128 128 / .25); border-radius: .75rem; padding: .75rem 1rem;">
        <strong>Modifications</strong>
        @if ($log->isEmpty())
            <p style="opacity: .7; margin-top: .35rem;">No grade changes yet.</p>
        @else
            <table style="width: 100%; border-collapse: collapse; margin-top: .35rem;">
                <thead>
                    <tr style="border-bottom: 1px solid rgb(128 128 128 / .3); text-align: left;">
                        <th style="padding: .3rem;">Date</th><th style="padding: .3rem;">Subject</th><th style="padding: .3rem;">Period</th>
                        <th style="padding: .3rem; text-align: right;">Old</th><th style="padding: .3rem; text-align: right;">New</th>
                        <th style="padding: .3rem;">Reason</th><th style="padding: .3rem;">Approved by</th><th style="padding: .3rem;">Changed by</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($log as $m)
                        <tr style="border-bottom: 1px solid rgb(128 128 128 / .15);">
                            <td style="padding: .3rem;">{{ $m->created_at->format('M j, Y g:i A') }}</td>
                            <td style="padding: .3rem;">{{ $m->enrollmentSubject->subject->code }}</td>
                            <td style="padding: .3rem;">{{ $m->period === 'final' ? 'Final (INC converted)' : ($periods[$m->period] ?? $m->period) }}</td>
                            <td style="padding: .3rem; text-align: right;">{{ $n($m->old_grade) ?: '-' }}</td>
                            <td style="padding: .3rem; text-align: right; font-weight: 600;">{{ $n($m->new_grade) }}</td>
                            <td style="padding: .3rem;">{{ $m->reason }}</td>
                            <td style="padding: .3rem;">{{ $m->approved_by ?: '-' }}</td>
                            <td style="padding: .3rem;">{{ $m->modifier?->name ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
