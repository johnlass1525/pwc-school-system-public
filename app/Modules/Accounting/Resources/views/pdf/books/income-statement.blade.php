@extends('registrar::pdf.layout')
@section('title', 'Income statement')
@section('content')
    @php $b = fn ($v) => number_format((float) $v, 2); $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('F j, Y'); @endphp
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Income statement</div>
    <p class="c">For the period {{ $day($from) }} to {{ $day($to) }}</p>
    <table class="grid" style="width: 80%; margin: 0 auto;">
        <tbody>
            <tr class="b"><td colspan="2">REVENUE</td></tr>
            @forelse ($income['revenue'] as $row)
                <tr><td style="padding-left: 18px;">{{ $row['account']->name }}</td><td class="r" style="width: 28%;">{{ $row['signed'] < 0 ? '('.$b($row['amount']).')' : $b($row['amount']) }}</td></tr>
            @empty
                <tr><td colspan="2" class="muted" style="padding-left: 18px;">None</td></tr>
            @endforelse
            <tr class="b"><td>Net revenue</td><td class="r">{{ $b($income['total_revenue']) }}</td></tr>
            <tr class="b"><td colspan="2">EXPENSES</td></tr>
            @forelse ($income['expense'] as $row)
                <tr><td style="padding-left: 18px;">{{ $row['account']->name }}</td><td class="r">{{ $b($row['signed']) }}</td></tr>
            @empty
                <tr><td colspan="2" class="muted" style="padding-left: 18px;">None</td></tr>
            @endforelse
            <tr class="b"><td>Total expenses</td><td class="r">{{ $b($income['total_expense']) }}</td></tr>
            <tr class="b"><td>{{ $income['net_income'] < 0 ? 'NET LOSS' : 'NET INCOME' }}</td><td class="r">{{ $b($income['net_income']) }}</td></tr>
        </tbody>
    </table>
    @include('accounting::pdf.books.signatures')
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. Amounts in Philippine pesos; discounts and scholarships are shown in parentheses.</div>
@endsection
