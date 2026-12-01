@php $peso = fn ($v) => 'Php '.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

@if (! $summary)
    <p class="fees-muted">Choose the student and the school year / semester.</p>
@elseif (! $summary['assessed'])
    <div class="fees-note">This semester is not assessed yet. Save the assessment first; the discount is a percent of its fees.</div>
@else
    @if ($existing->isNotEmpty())
        <div class="fees-note" style="margin-bottom: 0.5rem;">
            <strong>Student is already having discount:</strong>
            @foreach ($existing as $a)
                {{ $a->description }} ({{ $peso($a->amount) }}){{ $loop->last ? '' : ';' }}
            @endforeach
        </div>
    @endif
    <table class="fees-table" style="max-width: 28rem; margin-left: auto;">
        <tr><td>Tuition fee</td><td class="r">{{ $peso($summary['tuition']) }}</td></tr>
        <tr><td>Miscellaneous fee</td><td class="r">{{ $peso($summary['misc']) }}</td></tr>
        <tr class="total"><td>Total tuition fee</td><td class="r">{{ $peso($summary['total']) }}</td></tr>
        <tr>
            <td>Discount @if ($new > 0)<span class="fees-muted">(this adjustment {{ $peso($new) }})</span>@endif</td>
            <td class="r">{{ $peso($summary['discount']) }}</td>
        </tr>
        <tr class="total"><td>Total amount payable</td><td class="r">{{ $peso($summary['payable']) }}</td></tr>
    </table>
@endif
