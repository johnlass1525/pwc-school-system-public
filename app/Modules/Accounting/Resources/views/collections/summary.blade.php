@php $peso = fn ($v) => '₱'.number_format((float) $v, 2); @endphp
@include('accounting::partials.styles')

<div class="fees-box">
    <div class="fees-stats">
        <div class="fees-stat"><div class="k">Total collection</div><div class="v" style="color: var(--primary-700)">{{ $peso($total['total']) }}</div></div>
        <div class="fees-stat"><div class="k">Valid ORs</div><div class="v">{{ number_format($total['ors']) }}</div></div>
        @foreach ($methods as $key => $label)
            <div class="fees-stat"><div class="k">{{ $label }}</div><div class="v">{{ $peso($total['by_method'][$key]) }}</div></div>
        @endforeach
        <div class="fees-stat"><div class="k">Cancelled ORs (not counted)</div><div class="v">{{ $cancelled }}{{ $cancelled ? ' · '.$peso($cancelled_amount) : '' }}</div></div>
    </div>

    @if ($rows->isEmpty())
        <p class="fees-muted">No collections in this period.</p>
    @else
        <div style="overflow-x: auto;">
            <table class="fees-table">
                <thead><tr><th>{{ $groupLabel }}</th><th class="r">ORs</th>@foreach ($methods as $label)<th class="r">{{ $label }}</th>@endforeach<th class="r">Total</th><th class="r">Share</th></tr></thead>
                <tbody>
                    @foreach ([...$rows, $total] as $row)
                        <tr @class(['total' => $loop->last])>
                            <td>{{ $row['label'] }}</td>
                            <td class="r">{{ number_format($row['ors']) }}</td>
                            @foreach ($methods as $key => $label)<td class="r">{{ $peso($row['by_method'][$key]) }}</td>@endforeach
                            <td class="r"><b>{{ $peso($row['total']) }}</b></td>
                            <td class="r">{{ $total['total'] > 0 ? number_format($row['total'] / $total['total'] * 100, 1).'%' : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
