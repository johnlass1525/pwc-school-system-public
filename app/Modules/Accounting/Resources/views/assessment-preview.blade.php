@php
    $peso = fn ($v) => '₱'.number_format((float) $v, 2);
    $units = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp
@include('accounting::partials.styles')

@if ($result)
    @php
        $byCategory = collect($result['lines'])->groupBy(fn ($l) => $l['category']->value);
        $changed = $saved && (abs((float) $saved->net - $result['net']) > 0.001 || abs((float) $saved->tuition_units - $result['units']) > 0.001);
    @endphp
    <div class="fees-box">
        @php($noSection = $subjects->reject(fn ($s) => $s->effectiveSectionId()))
        @if ($noSection->isNotEmpty())
            <div class="fees-note">
                No section for {{ $noSection->map(fn ($s) => $s->subject?->code)->filter()->implode(', ') }}, so the Certification of Registration
                can't show its schedule and room. Set it on Change of subjects → Change schedule (or the enrollment's section on Change section).
            </div>
        @endif
        @if ($changed)
            <div class="fees-note">
                The fees below differ from the saved assessment ({{ $peso($saved->net) }}, {{ $units($saved->tuition_units) }} units).
                Subjects or fees changed since it was saved: re-assess to update it.
            </div>
        @endif

        <div class="fees-cols">
            <div class="fees-card">
                <h4>Fees ({{ $units($result['units']) }} tuition units, {{ $subjects->count() }} subjects)</h4>
                @if ($result['lines'] === [])
                    <p class="fees-muted">No fees apply. Set up the fees of this school year in Fee maintenance → Fees.</p>
                @else
                    <table class="fees-table">
                        <thead><tr><th>Fee</th><th class="r">Amount</th></tr></thead>
                        <tbody>
                            @foreach (\App\Modules\Accounting\Enums\FeeCategory::cases() as $category)
                                @continue(! $byCategory->has($category->value))
                                <tr class="group"><td>{{ $category->getLabel() }}</td><td class="r">{{ $peso($byCategory[$category->value]->sum('amount')) }}</td></tr>
                                @foreach ($byCategory[$category->value] as $line)
                                    <tr>
                                        <td>{{ $line['description'] }} @if ($line['counts_as_tuition'] && $category !== \App\Modules\Accounting\Enums\FeeCategory::Tuition)<span class="fees-muted">(as tuition)</span>@endif</td>
                                        <td class="r">{{ $peso($line['amount']) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                            <tr class="total"><td>Total fees</td><td class="r">{{ $peso($result['gross']) }}</td></tr>
                            @if ($result['discount'] > 0)
                                <tr><td>Less: payment scheme discount</td><td class="r">({{ $peso($result['discount']) }})</td></tr>
                            @endif
                            <tr class="total"><td>Total assessment</td><td class="r">{{ $peso($result['net']) }}</td></tr>
                        </tbody>
                    </table>
                @endif
            </div>

            <div class="fees-box" style="align-content: start;">
                <div class="fees-card">
                    <h4>Installments</h4>
                    <table class="fees-table">
                        <thead><tr><th>Payment</th><th>Due</th><th class="r">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($result['installments'] as $i)
                                <tr>
                                    <td>{{ $i['label'] }}</td>
                                    <td>{{ $i['due_on'] ? \Illuminate\Support\Carbon::parse($i['due_on'])->format('M j, Y') : '-' }}</td>
                                    <td class="r">{{ $peso($i['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($account)
                    <div class="fees-card">
                        <h4>Account this term</h4>
                        <table class="fees-table">
                            <tr><td>Assessment (saved)</td><td class="r">{{ $peso($account['assessed']) }}</td></tr>
                            <tr><td>Adjustments</td><td class="r">{{ $peso($account['adjustments']) }}</td></tr>
                            <tr><td>Payments</td><td class="r">({{ $peso($account['paid']) }})</td></tr>
                            <tr class="total"><td>Balance</td><td class="r">{{ $peso($account['balance']) }}</td></tr>
                        </table>
                    </div>
                @endif

                @if (($otherPayments ?? collect())->isNotEmpty())
                    <div class="fees-card">
                        <h4>Other fees paid this term</h4>
                        <p class="fees-muted" style="margin-bottom: .4rem;">Non-tuition (Other School Fees, other payments): paid when bought, not part of the balance.</p>
                        <table class="fees-table">
                            <thead><tr><th>OR no.</th><th>Date</th><th>Fee</th><th class="r">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($otherPayments as $line)
                                    <tr @class(['cancelled' => $line->payment->isCancelled()])>
                                        <td>{{ $line->payment->or_no }}</td>
                                        <td>{{ $line->payment->paid_on?->format('M j, Y') }}</td>
                                        <td>{{ $line->description }}</td>
                                        <td class="r">{{ $peso($line->amount) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="total"><td colspan="3">Total paid</td><td class="r">{{ $peso($otherPayments->reject(fn ($l) => $l->payment->isCancelled())->sum('amount')) }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endif
