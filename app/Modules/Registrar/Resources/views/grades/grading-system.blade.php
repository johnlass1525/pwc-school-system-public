{{-- Grades > Grading System: the school year's grading setup per department. --}}
@php($n = fn ($v) => \App\Modules\Registrar\Services\GradingService::number((float) $v))
<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1rem;">
    @foreach ($departments as $d)
        <div class="fi-section" style="border: 1px solid rgb(128 128 128 / .25); border-radius: .75rem; padding: .9rem 1rem; font-size: .875rem;">
            <div style="display: flex; justify-content: space-between; align-items: baseline; gap: .5rem;">
                <strong>{{ $d['label'] }}</strong>
                <span style="opacity: .65; font-size: .75rem;">{{ $d['own'] ? 'This school year' : 'Carried from an earlier year / default' }}</span>
            </div>
            <table style="width: 100%; margin-top: .5rem; border-collapse: collapse;">
                <tr><th style="text-align: left; font-weight: 600; padding: .15rem 0;">Grading period</th><th style="text-align: right; font-weight: 600;">Weight</th></tr>
                @php($total = array_sum($d['rules']['weights']))
                @foreach ($d['rules']['periods'] as $key => $label)
                    <tr>
                        <td style="padding: .15rem 0;">{{ $label }}</td>
                        <td style="text-align: right;">{{ $total > 0 ? $n(round($d['rules']['weights'][$key] / $total * 100, 2)).'%' : '-' }}</td>
                    </tr>
                @endforeach
            </table>
            <div style="margin-top: .5rem;">
                Passing grade: <strong>{{ $n($d['rules']['passing']) }}</strong>
                @unless ($d['points']) &middot; Lowest grade: <strong>{{ $n($d['rules']['lowest']) }}</strong> @endunless
            </div>
            @if ($d['points'])
                <div style="margin-top: .25rem;">Entry: <strong>{{ $d['entersPercentage'] ? 'Percentage, converted' : 'Grade (1.00-5.00)' }}</strong></div>
                @if ($d['entersPercentage'])
                    <div style="margin-top: .35rem; display: flex; flex-wrap: wrap; gap: .25rem .6rem; font-size: .8rem; opacity: .85;">
                        @foreach ($d['rules']['conversion'] as $row)
                            <span>{{ $n($row['min']) }}+ = {{ number_format($row['grade'], 2) }}</span>
                        @endforeach
                        <span>below = 5.00</span>
                    </div>
                @endif
            @endif
        </div>
    @endforeach
</div>
