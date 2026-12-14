<?php

namespace App\Support\Filament;

use App\Modules\Accounts\Enums\ParameterScreen;
use App\Modules\Accounts\Filament\SystemAdministrationMenu;
use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\HR\Filament\Pages\Edtr;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;
use Illuminate\Support\Collection;

class SchoolNavigation extends NavigationManager
{
    /** @return array<string, string> */
    public static function visibilityOptions(): array
    {
        $options = [];
        foreach (Filament::getPanel('admin')->getNavigationGroups() as $group) {
            $label = (string) ($group instanceof NavigationGroup ? $group->getLabel() : $group);
            if ($label !== SystemAdministrationMenu::GROUP) {
                $options['module:'.$label] = $label;
            }
        }

        foreach (SidebarSection::SECTIONS as $key => $section) {
            if ($key !== 'Set Parameters') {
                $label = $section['label'] ?? $key;
                $options[self::sectionKey($section['group'], $label)] = $section['group'].' › '.$label;
            }
        }

        foreach (['HR' => ['Personnel', 'Leave Application', 'Reports and Statistics'], 'Edtr' => array_keys(Edtr::SCREENS)] as $group => $sections) {
            foreach ($sections as $label) {
                $options[self::sectionKey($group, $label)] = $group.' › '.$label;
            }
        }

        return $options;
    }

    public function get(): array
    {
        $navigation = parent::get();
        if ($this->panel->getId() !== 'admin') {
            return $navigation;
        }

        $hidden = app(SystemParameters::class)->get(ParameterScreen::Links)['hidden'] ?? [];
        if ($hidden === []) {
            return $navigation;
        }

        foreach ($navigation as $key => $group) {
            $label = (string) $group->getLabel();
            if (in_array('module:'.$label, $hidden, true)) {
                unset($navigation[$key]);

                continue;
            }

            $items = Collection::make($group->getItems())->reject(fn (NavigationItem $item): bool => filled($item->getChildItems()) && in_array(self::sectionKey($label, (string) $item->getLabel()), $hidden, true));
            if ($items->isEmpty()) {
                unset($navigation[$key]);
            } else {
                $navigation[$key] = (clone $group)->items($items->values());
            }
        }

        return $navigation;
    }

    private static function sectionKey(string $group, string $label): string
    {
        return 'section:'.$group.'/'.$label;
    }
}
