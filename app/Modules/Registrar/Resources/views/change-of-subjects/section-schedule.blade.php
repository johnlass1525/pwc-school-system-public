{{-- Move students popup: the class schedule of the section this semester. --}}
<div style="overflow-x: auto">
    <table style="width: 100%; border-collapse: collapse; font-size: .82rem">
        <thead>
            <tr>
                @foreach (['Subject', 'Days / time', 'Room', 'Instructor'] as $header)
                    <th style="text-align: left; font-size: .74rem; padding: .35rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .6)">{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($schedules as $s)
                <tr>
                    <td style="padding: .35rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3)"><strong>{{ $s->subject?->code }}</strong> {{ $s->subject?->name }}</td>
                    <td style="padding: .35rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3)">{{ $s->schedule_text }}</td>
                    <td style="padding: .35rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3)">{{ $s->room?->code ?? 'TBA' }}</td>
                    <td style="padding: .35rem .5rem; border-bottom: 1px solid rgb(156 163 175 / .3)">{{ $s->instructor?->full_name ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" style="padding: .5rem; opacity: .7">No class schedule in this section this semester yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
