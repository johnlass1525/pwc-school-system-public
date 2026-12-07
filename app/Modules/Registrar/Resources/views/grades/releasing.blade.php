{{-- Grades > Grade Releasing: each grading period with its verified sheets and release. --}}
<div style="font-size: .875rem; border: 1px solid rgb(128 128 128 / .25); border-radius: .75rem; overflow: hidden;">
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="border-bottom: 1px solid rgb(128 128 128 / .3); text-align: left;">
                <th style="padding: .5rem .75rem;">Grading period</th>
                <th style="padding: .5rem .75rem;">Verified grade sheets</th>
                <th style="padding: .5rem .75rem;">Released</th>
                <th style="padding: .5rem .75rem;"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($periods as $p)
                <tr style="border-bottom: 1px solid rgb(128 128 128 / .15);">
                    <td style="padding: .5rem .75rem; font-weight: 600;">{{ $p['label'] }}</td>
                    <td style="padding: .5rem .75rem;">
                        {{ $p['verified'] }} of {{ $p['sheets'] }}
                        @if ($p['sheets'] > $p['verified'])<span style="opacity: .65;"> ({{ $p['sheets'] - $p['verified'] }} not verified yet)</span>@endif
                    </td>
                    <td style="padding: .5rem .75rem;">
                        @if ($p['release'])
                            {{ $p['release']->released_at->format('M j, Y g:i A') }}<span style="opacity: .65;">{{ $p['release']->releaser ? ' by '.$p['release']->releaser->name : '' }}</span>
                        @else
                            <span style="opacity: .65;">Not released</span>
                        @endif
                    </td>
                    <td style="padding: .5rem .75rem; text-align: right;">
                        @if ($p['release'])
                            {{ ($page->withdrawAction)(['period' => $p['key']]) }}
                        @else
                            {{ ($page->releaseAction)(['period' => $p['key']]) }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" style="padding: .75rem; opacity: .7;">Choose the school year / semester and department.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
