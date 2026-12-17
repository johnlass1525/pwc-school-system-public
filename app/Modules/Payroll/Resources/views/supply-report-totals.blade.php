<table class="pwc-supply-report-totals" aria-label="Totals for filtered results">
    <caption>Totals for filtered results</caption>
    <thead>
        <tr><th scope="col">Metric</th><th scope="col">Unit</th><th scope="col">Total</th></tr>
    </thead>
    <tbody>
        @foreach ($totals as $total)
            <tr>
                <th scope="row">{{ $total['label'] }}</th>
                <td>{{ $total['unit'] ?? '—' }}</td>
                <td>{{ is_string($total['value']) ? '₱'.number_format((float) $total['value'], 2) : number_format($total['value']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
