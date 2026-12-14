@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Total collection</div><div class="v" style="color: var(--primary-700)">{{ $peso($total) }}</div></div>
        @foreach ($sections as $section)
            <div class="fees-stat"><div class="k">{{ \Illuminate\Support\Str::before($section['label'], ' (') }}</div><div class="v">{{ $peso($section['total']) }}</div></div>
        @endforeach
    </div>

    @foreach ($sections as $section)
        <div class="fees-card">
            <h4>{{ $section['label'] }}</h4>
            @if ($section['rows']->isEmpty())
                <p class="fees-muted">None in this period.</p>
            @else
                <table class="fees-table">
                    <thead><tr><th>{{ $loop->last ? 'Fee / item' : 'Department' }}</th><th class="r">ORs</th><th class="r">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($section['rows'] as $row)
                            <tr><td>{{ $row['label'] }}</td><td class="r">{{ $row['count'] }}</td><td class="r">{{ $peso($row['amount']) }}</td></tr>
                        @endforeach
                        <tr class="total"><td colspan="2">Total</td><td class="r">{{ $peso($section['total']) }}</td></tr>
                    </tbody>
                </table>
            @endif
        </div>
    @endforeach
</div>
