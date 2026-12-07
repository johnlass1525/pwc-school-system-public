@php($theme = app(\App\Support\SchoolTheme::class))

<style>
    :root {
        @foreach ($theme->primary() as $level => $shade)
            --school-primary-{{ $level }}: {{ $shade }};
        @endforeach
        --school-accent: {{ $theme->accent() }};
    }
</style>
