@extends('registrar::pdf.layout')

@section('title', $title)

@isset($columnWidths)
    @push('styles')
        <style>
            table.grid.compact-report { table-layout: fixed; }
            table.grid.compact-report th,
            table.grid.compact-report td {
                font-size: 9px;
                line-height: 1.2;
                padding: 2px 3px;
                vertical-align: top;
                overflow-wrap: break-word;
            }
        </style>
    @endpush
@endisset

@section('content')
    @include('registrar::pdf.partials.header')

    <div class="doc-title">{{ $title }}</div>
    @if (filled($subtitle ?? null))
        <p class="c muted" style="margin: -6px 0 10px;">{{ $subtitle }}</p>
    @endif

    @if (isset($view))
        {{-- Statistics / summary: the page's own view, with printable table borders. --}}
        <style>
            .rpt-table, .rpt-table th, .rpt-table td { border: 1px solid #777; }
            .rpt-table th { background: #e8edf7; font-size: 9.5px; padding: 4px 5px; }
            .rpt-table td { padding: 3px 5px; }
            .rpt-table .r { text-align: right; }
            .rpt-table tr.total td { font-weight: bold; }
            .stat-cards { display: block; margin-bottom: 10px; }
            .stat-card { display: inline-block; border: 1px solid #777; padding: 4px 8px; margin: 0 4px 4px 0; }
            .stat-card .k { font-size: 8.5px; color: #555; }
            .stat-card .v { font-size: 12px; font-weight: bold; }
        </style>
        @include($view, $data)
    @else
        <table @class(['grid', 'compact-report' => isset($columnWidths)])>
            <thead>
                <tr>
                    @foreach ($columns as $index => $column)
                        <th @isset($columnWidths[$index]) style="width: {{ $columnWidths[$index] }}%" @endisset>{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @php $group = null; @endphp
                @forelse ($rows as $row)
                    @if (($row['group'] ?? null) !== null && $row['group'] !== $group)
                        @php $group = $row['group']; @endphp
                        <tr><td colspan="{{ count($columns) }}" class="b" style="background: #f3f4f6;">{{ $group }}</td></tr>
                    @endif
                    <tr>
                        @foreach ($row['cells'] as $cell)
                            <td>{!! nl2br(e($cell)) !!}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}" class="c muted">Nothing to list.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="muted" style="margin-top: 6px;">{{ count($rows) }} {{ \Illuminate\Support\Str::plural('row', count($rows)) }}</p>
    @endif

    <p class="muted" style="margin-top: 14px;">Printed {{ now()->format('F j, Y g:i A') }} by {{ auth()->user()?->name }}</p>
@endsection
