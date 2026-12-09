<?php

namespace App\Providers\Filament;

use App\Modules\Students\Enums\StudentPortalPage;
use App\Support\SchoolTheme;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

use function Filament\Support\original_request;

class StudentPanelProvider extends SchoolPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->schoolPanel($panel)
            ->id('student')
            ->path('student')
            ->authGuard('student')
            ->homeUrl(fn (): string => route('student-portal.home'))
            ->brandName(fn (): string => 'Student Portal · '.app(SchoolTheme::class)->name())
            ->globalSearch(false)
            ->userMenu(false)
            ->navigationGroups([
                NavigationGroup::make(StudentPortalPage::ACCOUNT),
                NavigationGroup::make(StudentPortalPage::PERFORMANCE),
            ])
            ->navigationItems(array_map($this->navigationItem(...), StudentPortalPage::cases(), array_keys(StudentPortalPage::cases())))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): View => view('students::portal.sign-out'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('students::portal.styles'));
    }

    private function navigationItem(StudentPortalPage $page, int $sort): NavigationItem
    {
        return NavigationItem::make($page->label())->group($page->group())->sort($sort)->icon($page->icon())
            ->url(function () use ($page): string {
                $request = original_request();
                $selection = $page->usesSelectedEnrollment() ? array_filter([
                    'school_year' => $request->integer('school_year'),
                    'semester' => $request->integer('semester'),
                    'enrollment' => $request->integer('enrollment'),
                ]) : [];

                return route('student-portal.page', ['screen' => $page->value, ...$selection]);
            })
            ->isActiveWhen(function () use ($page): bool {
                $request = original_request();

                return $request->routeIs('student-portal.home')
                    ? $page === StudentPortalPage::Enrollment
                    : $request->routeIs('student-portal.page') && in_array($request->route('screen'), [$page, $page->value], true);
            });
    }
}
