{{-- Grades > Grade Certification: the final grades that the certification lists. --}}
@php($decimals = $card['usesPoints'] ? 2 : 0)
<div style="font-size: .875rem; border: 1px solid rgb(128 128 128 / .25); border-radius: .75rem; padding: .75rem 1rem;">
    @if ($unverified)
        <p style="margin-bottom: .5rem; color: rgb(217 119 6);">Not all grade sheets are verified yet for: {{ implode(', ', $unverified) }}.</p>
    @endif
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 1px solid rgb(128 128 128 / .3); text-align: left;">
                <th style="padding: .3rem;">Code</th>
                <th style="padding: .3rem;">Subject</th>
                @if ($card['usesPoints'])<th style="padding: .3rem; text-align: right;">Units</th>@endif
                <th style="padding: .3rem; text-align: right;">Final grade</th>
                <th style="padding: .3rem;">Remark</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($card['rows'] as $row)
                <tr style="border-bottom: 1px solid rgb(128 128 128 / .15);">
                    <td style="padding: .3rem;">{{ $row['code'] }}</td>
                    <td style="padding: .3rem;">{{ $row['name'] }}</td>
                    @if ($card['usesPoints'])<td style="padding: .3rem; text-align: right;">{{ number_format($row['units'], 1) }}</td>@endif
                    <td style="padding: .3rem; text-align: right; font-weight: 600;">{{ $row['final'] === null ? '' : number_format($row['final'], $decimals) }}</td>
                    <td style="padding: .3rem;">{{ $row['remark'] }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="{{ $card['usesPoints'] ? 3 : 2 }}" style="padding: .3rem; text-align: right; font-weight: 600;">{{ $card['averageLabel'] }}</td>
                <td style="padding: .3rem; text-align: right; font-weight: 600;">{{ $card['average'] === null ? '' : number_format($card['average'], $decimals) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
</div>
