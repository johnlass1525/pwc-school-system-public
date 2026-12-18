<?php

namespace App\Providers\Filament;

use App\Modules\Students\Enums\StudentPortalPage;
use App\Support\SchoolTheme;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;

use function Filament\Support\original_request;

class StudentPanelProvider extends SchoolPanelProvider
{
    protected const PORTAL = 'student';

    protected const PORTAL_NAME = 'Student Portal';

    public function panel(Panel $panel): Panel
    {
        return $this->schoolPanel($panel)
            ->id(static::PORTAL)
            ->path(static::PORTAL)
            ->authGuard(static::PORTAL)
            ->homeUrl(fn (): string => route(static::PORTAL.'-portal.home'))
            ->brandName(fn (): string => static::PORTAL_NAME.' · '.app(SchoolTheme::class)->name())
            ->globalSearch(false)
            ->userMenu(false)
            ->navigationGroups([
                NavigationGroup::make(StudentPortalPage::ACCOUNT),
                NavigationGroup::make(StudentPortalPage::PERFORMANCE),
            ])
            ->navigationItems([
                ...array_map($this->navigationItem(...), StudentPortalPage::cases(), array_keys(StudentPortalPage::cases())),
                // Students evaluate their instructors here (no separate sign-in link on the sign-in page, 2026-12-18).
                ...static::PORTAL === 'student' ? [NavigationItem::make('Faculty Evaluation')->group(StudentPortalPage::ACCOUNT)
                    ->sort(count(StudentPortalPage::cases()))->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->url(fn (): string => route('student-evaluation.index'))] : [],
            ])
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): View => view('students::portal.sign-out', ['portalRoute' => static::PORTAL.'-portal']))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('students::portal.styles'));
    }

    /** @return array<string, int> */
    protected function navigationParameters(): array
    {
        return [];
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

                return route(static::PORTAL.'-portal.page', ['screen' => $page->value, ...$this->navigationParameters(), ...$selection]);
            })
            ->isActiveWhen(function () use ($page): bool {
                $request = original_request();

                return $request->routeIs(static::PORTAL.'-portal.home')
                    ? $page === StudentPortalPage::Enrollment
                    : $request->routeIs(static::PORTAL.'-portal.page') && in_array($request->route('screen'), [$page, $page->value], true);
            });
    }
}
