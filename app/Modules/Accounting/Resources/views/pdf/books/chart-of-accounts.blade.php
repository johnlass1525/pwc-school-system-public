@extends('registrar::pdf.layout')
@section('title', 'Chart of accounts')
@section('content')
    @include('registrar::pdf.partials.header')
    <div class="doc-title">Chart of accounts</div>
    <p class="c">Balances as of {{ today()->format('F j, Y') }}</p>
    <table class="grid">
        <thead><tr><th style="width: 10%;">Code</th><th>Account</th><th style="width: 14%;">Type</th><th style="width: 18%;">Parent</th><th class="r" style="width: 15%;">Balance</th><th style="width: 9%;">Status</th></tr></thead>
        <tbody>
            @foreach ($accounts->groupBy(fn ($a) => $a->type->getLabel()) as $type => $group)
                <tr class="b"><td colspan="6">{{ mb_strtoupper($type) }}</td></tr>
                @foreach ($group as $a)
                    <tr>
                        <td>{{ $a->code }}</td>
                        <td>{{ $a->name }}{{ $a->is_contra ? ' (contra)' : '' }}</td>
                        <td>{{ $a->type->getLabel() }}</td>
                        <td>{{ $a->parent?->label() }}</td>
                        <td class="r">{{ isset($balances[$a->id]) ? number_format($balances[$a->id], 2) : '' }}</td>
                        <td>{{ $a->is_active ? 'Active' : 'Inactive' }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
    <div class="footer">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}. {{ $accounts->count() }} accounts.</div>
@endsection
