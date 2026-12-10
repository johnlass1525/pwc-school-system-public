@props([
    'icon' => null,
    'label' => null,
    'sidebarCollapsible' => true,
])

{{-- An old-system page not built yet (e.g. Registrar > Old Student Data Mgmt): shown greyed out, without a link. --}}
<li class="fi-sidebar-item">
    <span aria-disabled="true" title="Page unavailable" class="fi-sidebar-item-btn pwc-sidebar-unavailable">
        {{ \Filament\Support\generate_icon_html($icon, attributes: new \Filament\Support\View\ComponentAttributeBag(['class' => 'fi-sidebar-item-icon'])) }}
        <span class="fi-sidebar-item-label" @if ($sidebarCollapsible && filament()->isSidebarCollapsibleOnDesktop()) x-show="$store.sidebar.isOpen" @endif>{{ $label }}</span>
    </span>
</li>
