<?php

namespace App\Support\Filament;

/**
 * For a page or resource listed in a sidebar dropdown (SidebarSection): adds the dropdown named by its
 * $navigationParentItem to its navigation items, so the dropdown shows whenever the user can open one of its pages.
 */
trait InSidebarSection
{
    public static function getNavigationItems(): array
    {
        return [SidebarSection::forPage(static::getNavigationParentItem(), static::getNavigationGroup()), ...parent::getNavigationItems()];
    }
}
