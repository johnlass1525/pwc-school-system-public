@props([
    'activeChildItems' => false,
    'badge' => null,
    'badgeColor' => null,
    'childItems' => [],
    'icon' => null,
    'label' => null,
    'sidebarCollapsible' => true,
])

@php
    use Filament\Support\Icons\Heroicon;
    use Filament\Support\View\ComponentAttributeBag;

    $sidebarCollapsible = $sidebarCollapsible && filament()->isSidebarCollapsibleOnDesktop();
@endphp

<li {{ $attributes->whereStartsWith('data-') }}>
    <details class="fi-sidebar-item fi-sidebar-item-has-url pwc-sidebar-section" @if ($activeChildItems) open @endif>
        <summary
            class="fi-sidebar-item-btn pwc-sidebar-section-toggle"
            aria-label="{{ $label }}"
            @if ($sidebarCollapsible)
                x-bind:title="$store.sidebar.isOpen ? null : @js($label)"
                x-on:click="
                    if (! $store.sidebar.isOpen) {
                        $event.preventDefault()
                        $store.sidebar.open()
                        const group = $el.closest('[data-group-label]')?.dataset.groupLabel
                        if (group && $store.sidebar.groupIsCollapsed(group)) {
                            $store.sidebar.toggleCollapsedGroup(group)
                        }
                        $el.parentElement.open = true
                    }
                "
            @endif
        >
            {{ \Filament\Support\generate_icon_html($icon, attributes: new ComponentAttributeBag(['class' => 'fi-sidebar-item-icon'])) }}
            <span class="fi-sidebar-item-label" @if ($sidebarCollapsible) x-show="$store.sidebar.isOpen" @endif>{{ $label }}</span>
            @if (filled($badge))
                <span class="fi-sidebar-item-badge-ctn" @if ($sidebarCollapsible) x-show="$store.sidebar.isOpen" @endif>
                    <x-filament::badge :color="$badgeColor">{{ $badge }}</x-filament::badge>
                </span>
            @endif
            <span class="pwc-sidebar-section-chevron" aria-hidden="true" @if ($sidebarCollapsible) x-show="$store.sidebar.isOpen" @endif>
                {{ \Filament\Support\generate_icon_html(Heroicon::ChevronDown) }}
            </span>
        </summary>

        <ul class="pwc-sidebar-section-items" @if ($sidebarCollapsible) x-show="$store.sidebar.isOpen" @endif>
            @foreach ($childItems as $item)
                @php($itemUrl = $item->getUrl())
                @if (count($item->getChildItems()))
                    {{-- A dropdown inside the dropdown, e.g. Fee maintenance > Fees > College, BED / SHS. --}}
                    <li class="fi-sidebar-item">
                        <details class="pwc-sidebar-subsection" @if ($item->isActive()) open @endif>
                            <summary class="fi-sidebar-item-btn pwc-sidebar-subsection-toggle" aria-label="{{ $item->getLabel() }}">
                                <span class="fi-sidebar-item-label">{{ $item->getLabel() }}</span>
                                <span class="pwc-sidebar-section-chevron" aria-hidden="true">
                                    {{ \Filament\Support\generate_icon_html(Heroicon::ChevronDown) }}
                                </span>
                            </summary>
                            <ul class="pwc-sidebar-section-items">
                                @foreach ($item->getChildItems() as $child)
                                    <x-filament-panels::sidebar.item
                                        :active="$child->isActive()"
                                        :label="$child->getLabel()"
                                        :sidebar-collapsible="$sidebarCollapsible"
                                        :url="$child->getUrl()"
                                    />
                                @endforeach
                            </ul>
                        </details>
                    </li>
                @elseif ($itemUrl)
                    <x-filament-panels::sidebar.item
                        :active="$item->isActive()"
                        :label="$item->getLabel()"
                        :sidebar-collapsible="$sidebarCollapsible"
                        :url="$itemUrl"
                    />
                @else
                    <li class="fi-sidebar-item">
                        <span aria-disabled="true" title="Page unavailable" class="fi-sidebar-item-btn pwc-sidebar-unavailable">
                            <span class="fi-sidebar-item-label">{{ $item->getLabel() }}</span>
                        </span>
                    </li>
                @endif
            @endforeach
        </ul>
    </details>
</li>
