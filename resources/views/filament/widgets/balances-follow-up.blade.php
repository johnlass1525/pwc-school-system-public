<x-filament-widgets::widget>
    <x-filament::section heading="Balances to follow up" description="Largest overdue balances, this school year">
        <x-slot name="afterHeader">
            <x-filament::link :href="$url" size="sm">Students with balances</x-filament::link>
        </x-slot>
        @if ($accounts->isEmpty())
            <p style="font-size: .85rem; opacity: .7;">No balances.</p>
        @else
            <table style="width: 100%; font-size: .82rem; border-collapse: collapse;">
                <thead><tr style="text-align: left; opacity: .7; font-size: .74rem;"><th style="padding: .3rem 0;">Student</th><th>Level</th><th style="text-align: right;">Overdue</th><th style="text-align: right;">Balance</th></tr></thead>
                <tbody>
                    @foreach ($accounts as $a)
                        @php $e = $a['enrollment']; @endphp
                        <tr style="border-top: 1px solid rgb(156 163 175 / .25);">
                            <td style="padding: .35rem 0;"><a href="{{ \App\Modules\Accounting\Filament\Pages\StudentLedger::getUrl(['student' => $e->student_id]) }}" style="font-weight: 500;">{{ $e->student->full_name }}</a></td>
                            <td>{{ $e->program?->code ?? $e->gradeLevel?->name }}</td>
                            <td style="text-align: right; {{ $a['overdue'] > 0 ? 'color: rgb(220 38 38);' : '' }}">{{ $a['overdue'] > 0 ? '₱'.number_format($a['overdue'], 2) : '-' }}</td>
                            <td style="text-align: right; font-weight: 600;">₱{{ number_format($a['balance'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
