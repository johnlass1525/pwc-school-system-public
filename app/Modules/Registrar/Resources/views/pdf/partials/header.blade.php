<div class="header">
    @if ($school['logo'])
        <img src="{{ $school['logo'] }}" alt="">
    @endif
    <div class="school">{{ $school['name'] }}</div>
    @if ($school['address'])
        <div class="sub">{{ $school['address'] }}</div>
    @endif
    @if ($school['contact'] || $school['deped_school_id'])
        <div class="sub">
            {{ $school['contact'] }}
            @if ($school['contact'] && $school['deped_school_id']) &middot; @endif
            @if ($school['deped_school_id']) School ID {{ $school['deped_school_id'] }} @endif
        </div>
    @endif
    <div style="clear: both;"></div>
</div>
