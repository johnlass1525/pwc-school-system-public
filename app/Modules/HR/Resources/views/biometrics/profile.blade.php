<section @class(['attendance-profile', 'attendance-profile-student' => $punch['type'] === 'Student assistant'])
    id="attendance-profile" aria-labelledby="profile-name">
    <div class="profile-portrait" aria-hidden="true">
        <span>{{ $punch['initials'] }}</span>
        @if ($punch['photo_path'])
            <img id="attendance-photo" src="{{ asset('storage/'.$punch['photo_path']) }}" alt="">
        @endif
    </div>
    <div class="profile-details">
        <p class="profile-role">{{ $punch['type'] }}</p>
        <img class="profile-logo" src="{{ app(\App\Support\SchoolTheme::class)->logoUrl() }}" width="84" height="84" alt="">
        <h2 class="profile-name" id="profile-name">{{ $punch['name'] }}</h2>
        <p class="profile-id">{{ match ($punch['type']) { 'Student assistant' => 'Student ID', 'Employee' => 'Employee ID', default => 'Personnel ID' } }} {{ $punch['number'] }}</p>
        <p class="profile-punch">
            <strong>{{ $punch['direction'] }}</strong>
            <span>{{ $punch['time'] }}</span>
        </p>
    </div>
</section>
