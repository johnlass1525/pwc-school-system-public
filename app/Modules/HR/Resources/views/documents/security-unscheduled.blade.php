<ul class="space-y-2">
    @forelse ($people as $person)
        <li>{{ $person->personnel_no }} · {{ $person->full_name }} · {{ $person->designation->getLabel() }}</li>
    @empty
        <li>Every active person has an individual schedule.</li>
    @endforelse
</ul>
