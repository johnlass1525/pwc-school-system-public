<?php

namespace App\Support\Filament;

use App\Modules\Accounts\Filament\SystemAdministrationMenu;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

/**
 * Sidebar dropdowns (sub modules) inside a menu, like Edtr: click to open or close, open while one of their pages is
 * shown, pages listed without tree dots (the shared sidebar section view, turned on by data-sidebar-section).
 * A page joins one by setting $navigationGroup and $navigationParentItem and using InSidebarSection.
 */
final class SidebarSection
{
    /** @var array<string, array{group: string, icon: Heroicon, sort: int}> dropdown label => its menu, icon and place */
    public const SECTIONS = [
        'Payment' => ['group' => 'Fees & Assessment', 'icon' => Heroicon::OutlinedBanknotes, 'sort' => 20],
        'Fee maintenance' => ['group' => 'Fees & Assessment', 'icon' => Heroicon::OutlinedWrenchScrewdriver, 'sort' => 90],
        'Grades' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedAcademicCap, 'sort' => 20],
        'Registrar setup' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedCog6Tooth, 'sort' => 90],
        'Class Programs' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedCalendarDays, 'sort' => 65],
        'Faculty' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedUserGroup, 'sort' => 70],
        'Advising & Scheduling' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedUserPlus, 'sort' => 75],
        'Change of Subjects' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedArrowsRightLeft, 'sort' => 80],
        'Statistics' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedChartBar, 'sort' => 85],
        'Reports' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedDocumentChartBar, 'sort' => 90],
        'User Management' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedUserGroup, 'sort' => 10],
        'Set Parameters' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedCog6Tooth, 'sort' => 20],
        'Override Parameters' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedAdjustmentsHorizontal, 'sort' => 30],
    ];

    /** The dropdown's own menu item; its pages are added under it by Filament (one copy is kept, the rest dropped). */
    public static function parent(string $label): NavigationItem
    {
        $section = self::SECTIONS[$label];

        return NavigationItem::make($label)
            ->group($section['group'])
            ->icon($section['icon'])
            ->extraAttributes(['data-sidebar-section' => str($label)->slug()->value()])
            ->sort($section['sort']);
    }
}
