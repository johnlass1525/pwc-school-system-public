@if ($attributes->has('data-edtr-section') || $attributes->has('data-leave-section') || $attributes->has('data-sidebar-section'))
    @include('filament.sidebar-section')
@elseif ($attributes->has('data-sidebar-unavailable'))
    @include('filament.sidebar-unavailable')
@else
    @include('filament-panels-stock::components.sidebar.item')
@endif
