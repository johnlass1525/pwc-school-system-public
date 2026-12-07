@forelse ($recentTaps as $tap)
    <li>
        <span class="tap-name" title="{{ $tap['name'] }}">{{ $tap['name'] }}</span>
        <span class="tap-direction">{{ $tap['direction'] }}</span>
        <span class="tap-time">{{ $tap['time'] }}</span>
    </li>
@empty
    <li class="tap-empty">Waiting for a verified tap</li>
@endforelse
