@include('accounting::partials.styles')
<div class="fees-box">
    <p class="fees-muted"><strong>SSS contribution table in effect today</strong> (monthly; EC is paid by the employer)</p>
    <table class="fees-table">
        <thead>
            <tr><th>Monthly compensation</th><th class="r">Salary credit</th><th class="r">Employee</th><th class="r">Employer</th><th class="r">EC</th><th class="r">Total</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>
                        @if ($row['from'] === null) Below {{ number_format($row['to'] + 0.01, 2) }}
                        @elseif ($row['to'] === null) {{ number_format($row['from'], 2) }} and over
                        @else {{ number_format($row['from'], 2) }} – {{ number_format($row['to'], 2) }}
                        @endif
                    </td>
                    <td class="r">{{ number_format($row['msc'], 2) }}</td>
                    <td class="r">{{ number_format($row['ee'], 2) }}</td>
                    <td class="r">{{ number_format($row['er'], 2) }}</td>
                    <td class="r">{{ number_format($row['ec'], 2) }}</td>
                    <td class="r">{{ number_format($row['total'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
