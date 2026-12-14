@extends('registrar::pdf.layout')

@section('title', 'List of tuition fee')

@section('content')
    @php
        $m = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
        $ordinal = fn (int $y) => $y.match ($y) { 1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th' }.' Year';
    @endphp

    @include('registrar::pdf.partials.header')

    <table class="grid" style="font-size: 8px; table-layout: fixed;">
        <thead>
            <tr><th colspan="{{ 4 + count($years) }}" class="c">LIST OF TUITION FEE FOR {{ str_replace('-', ' - ', $year->name) }}{{ $scheduleLabel ? ' ('.$scheduleLabel.')' : '' }}</th></tr>
            <tr>
                <th style="width: 27%;"></th>
                <th style="width: 8%;">Fee Type</th>
                <th style="width: 6%;">Compute Per Hr?</th>
                <th style="width: 8%;">ALL</th>
                @foreach ($years as $y)
                    <th>{{ $ordinal($y) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td>{{ $row['basis'] === \App\Modules\Accounting\Enums\FeeBasis::Fixed ? 'Total tuition' : 'Per unit' }}</td>
                    <td></td>
                    <td>{{ $m($row['all']) }}</td>
                    @foreach ($years as $y)
                        <td>{{ $m($row['years'][$y] ?? null) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ 4 + count($years) }}" class="c muted">No courses.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
