@extends('registrar::pdf.layout')

@section('title', 'List of fees')

@section('content')
    @php
        $m = fn ($v) => number_format((float) $v, 2);
        $tick = fn ($v) => $v ? '✓' : '';
    @endphp

    @include('registrar::pdf.partials.header')

    @foreach ($groups as $category => $byLevel)
        @php $cat = \App\Modules\Accounting\Enums\FeeCategory::from($category); @endphp
        <div class="doc-title" style="margin-top: {{ $loop->first ? 0 : 14 }}px;">List of {{ mb_strtolower($cat->getLabel()) }} for {{ $year->name }}</div>
        <p class="c b">{{ $course }}</p>

        <table class="grid" style="font-size: 8.5px;">
            <thead>
                <tr>
                    <th>Fee name</th><th>Hands-on subject</th><th class="r">Fee amount</th><th>Charge type</th><th>Sem</th>
                    <th>Charged once</th><th>Only foreign</th><th>Only new</th><th>Only old</th><th>Returnee</th><th>Yearly fee</th><th>Optional</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($byLevel as $level => $fees)
                    <tr><td colspan="12" class="b" style="background: #f6f3dc;">YEAR LEVEL :::: {{ $level }}</td></tr>
                    @foreach ($fees as $fee)
                        <tr>
                            <td>{{ $fee->name }}</td>
                            <td>{{ $fee->subject ? "({$fee->subject->code} - {$fee->subject->name})" : '' }}</td>
                            <td class="r">{{ $m($fee->amount) }}</td>
                            <td class="c">{{ match ($fee->basis) { \App\Modules\Accounting\Enums\FeeBasis::PerUnit => 'Per unit', \App\Modules\Accounting\Enums\FeeBasis::PerSubject => 'Per subject', default => 'Per type' } }}</td>
                            <td class="c">{{ $fee->term_type?->getLabel() ?? 'ALL' }}</td>
                            <td class="c">{{ $tick($fee->charged_once) }}</td>
                            <td class="c">{{ $tick($fee->foreign_only) }}</td>
                            <td class="c">{{ $tick($fee->charge_to === \App\Modules\Accounting\Enums\FeeChargeTo::New) }}</td>
                            <td class="c">{{ $tick($fee->charge_to === \App\Modules\Accounting\Enums\FeeChargeTo::Old) }}</td>
                            <td class="c">{{ $tick($fee->charge_to === \App\Modules\Accounting\Enums\FeeChargeTo::Returnee) }}</td>
                            <td class="c">{{ $tick($fee->yearly) }}</td>
                            <td class="c">{{ $tick($fee->is_optional) }}</td>
                        </tr>
                    @endforeach
                @endforeach
                <tr><td colspan="2" class="b">Total {{ mb_strtolower($cat->getLabel()) }}</td><td class="r b">{{ $m($byLevel->flatten()->sum('amount')) }}</td><td colspan="9"></td></tr>
            </tbody>
        </table>
    @endforeach

    @if ($groups->isEmpty())
        <p class="c muted">No fees in this list.</p>
    @endif
@endsection
