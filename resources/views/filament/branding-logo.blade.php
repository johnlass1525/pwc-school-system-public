@php($theme = app(\App\Support\SchoolTheme::class))

<div class="pwc-panel-brand">
    <img src="{{ $theme->logoUrl() }}" alt="" width="30" height="30">
    <span title="{{ $theme->name() }}">{{ $theme->name() }}</span>
</div>
