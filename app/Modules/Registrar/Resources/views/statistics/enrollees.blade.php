@include('registrar::reports.styles')
<style>
    .stat-cards { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 1rem; }
    @media (min-width: 768px) { .stat-cards { grid-template-columns: repeat(7, minmax(0, 1fr)); } }
    .stat-card { border: 1px solid var(--gray-200); border-radius: .75rem; padding: .6rem .8rem; }
    .stat-card .k { font-size: .75rem; color: var(--gray-500); }
    .stat-card .v { font-size: 1.25rem; font-weight: 700; }
</style>

@if (empty($stats))
    <p class="rpt-muted">Choose a school year.</p>
@elseif ($stats['totals']['total'] === 0)
    <p class="rpt-muted">No enrolled students for this school year and semester.</p>
@else
    <div class="stat-cards">
        @foreach (['total' => 'Enrollees', 'male' => 'Male', 'female' => 'Female', 'new' => 'New students', 'old' => 'Old students', 'block' => 'Block', 'irregular' => 'Irregular'] as $key => $label)
            <div class="stat-card"><div class="k">{{ $label }}</div><div class="v">{{ number_format($stats['totals'][$key]) }}</div></div>
        @endforeach
    </div>

    <table class="rpt-table" style="margin-bottom: 1rem;">
        <thead>
            <tr><th>Department</th><th class="r">Male</th><th class="r">Female</th><th class="r">New</th><th class="r">Old</th><th class="r">Block</th><th class="r">Irregular</th><th class="r">Total</th></tr>
        </thead>
        <tbody>
            @foreach ($stats['departments'] as $department => $c)
                <tr>
                    <td>{{ $department }}</td>
                    <td class="r">{{ $c['male'] }}</td><td class="r">{{ $c['female'] }}</td>
                    <td class="r">{{ $c['new'] }}</td><td class="r">{{ $c['old'] }}</td>
                    <td class="r">{{ $c['block'] }}</td><td class="r">{{ $c['irregular'] }}</td>
                    <td class="r"><strong>{{ $c['total'] }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="rpt-table">
        <thead><tr><th>Entered the school as</th><th class="r">Enrollees</th></tr></thead>
        <tbody>
            @foreach ($stats['entry'] as $entry => $count)
                <tr><td>{{ $entry }}</td><td class="r">{{ $count }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif
