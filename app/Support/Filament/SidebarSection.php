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
    /**
     * @var array<string, array{group: string, icon: Heroicon, sort: int, label?: string}> dropdown label (or a key, with
     *                                                                                     its shown label) => its menu, icon and place
     */
    public const SECTIONS = [
        // Admission: in the old system's admission menu order (AdmissionPage lists its single pages in between).
        "Student's Info Mgmt" => ['group' => 'Admission', 'icon' => Heroicon::OutlinedIdentification, 'sort' => 60],
        'Search' => ['group' => 'Admission', 'icon' => Heroicon::OutlinedMagnifyingGlass, 'sort' => 70],
        'Payment' => ['group' => 'Fees & Assessment', 'icon' => Heroicon::OutlinedBanknotes, 'sort' => 20],
        'Collections' => ['group' => 'Fees & Assessment', 'icon' => Heroicon::OutlinedPresentationChartBar, 'sort' => 60],
        'Receivables' => ['group' => 'Fees & Assessment', 'icon' => Heroicon::OutlinedDocumentChartBar, 'sort' => 70],
        'Fee maintenance' => ['group' => 'Fees & Assessment', 'icon' => Heroicon::OutlinedWrenchScrewdriver, 'sort' => 90],
        // Registrar: in the old system's REGISTRAR MANAGEMENT order (RegistrarMenu adds its single pages in between).
        'Curriculum' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedBookOpen, 'sort' => 10],
        'Subject Accreditation' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedBuildingLibrary, 'sort' => 20],
        'Grades' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedAcademicCap, 'sort' => 30],
        'TOR Encoding' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedDocumentText, 'sort' => 60],
        'ID Validation' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedIdentification, 'sort' => 130],
        'Graduates' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedAcademicCap, 'sort' => 140],
        'Registrar Reports' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedDocumentChartBar, 'sort' => 150, 'label' => 'Reports'],
        'Admission Requirements' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedClipboardDocumentCheck, 'sort' => 160],
        'Registrar setup' => ['group' => 'Registrar', 'icon' => Heroicon::OutlinedCog6Tooth, 'sort' => 190],
        'Rooms Monitoring' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedHomeModern, 'sort' => 62],
        'Class Programs' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedCalendarDays, 'sort' => 65],
        'Faculty' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedUserGroup, 'sort' => 70],
        'Advising & Scheduling' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedUserPlus, 'sort' => 75],
        'Change of Subjects' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedArrowsRightLeft, 'sort' => 80],
        'Statistics' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedChartBar, 'sort' => 85],
        'Reports' => ['group' => 'Enrollment', 'icon' => Heroicon::OutlinedDocumentChartBar, 'sort' => 90],
        'Payroll Reports' => ['group' => 'Payroll', 'icon' => Heroicon::OutlinedDocumentChartBar, 'sort' => 30, 'label' => 'Reports'],
        'User Management' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedUserGroup, 'sort' => 10],
        'Set Parameters' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedCog6Tooth, 'sort' => 20],
        'Override Parameters' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedAdjustmentsHorizontal, 'sort' => 30],
        'Application Fix' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedWrenchScrewdriver, 'sort' => 40],
        'System Tracking' => ['group' => SystemAdministrationMenu::GROUP, 'icon' => Heroicon::OutlinedClipboardDocumentList, 'sort' => 50],
    ];

    /**
     * The dropdown a page names in $navigationParentItem: by the label shown in its menu (e.g. Payroll's "Reports",
     * kept as "Payroll Reports" here so it does not clash with Enrollment's), else by key.
     */
    public static function forPage(string $parentItem, string|\UnitEnum|null $group): NavigationItem
    {
        $key = collect(self::SECTIONS)->search(fn (array $section, string $key) => $section['group'] === $group && ($section['label'] ?? $key) === $parentItem);

        return self::parent(is_string($key) ? $key : $parentItem);
    }

    /** The dropdown's own menu item; its pages are added under it by Filament (one copy is kept, the rest dropped). */
    public static function parent(string $label): NavigationItem
    {
        $section = self::SECTIONS[$label];

        return NavigationItem::make($section['label'] ?? $label)
            ->group($section['group'])
            ->icon($section['icon'])
            ->extraAttributes(['data-sidebar-section' => str($label)->slug()->value()])
            ->sort($section['sort']);
    }
}
