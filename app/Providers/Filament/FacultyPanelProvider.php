<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Modules\Accounts\Http\Middleware\RecordPanelPageVisit;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Filament\Auth\FacultyLogin;
use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Procurement\Filament\Pages\PurchaseApprovals;
use App\Support\SchoolTheme;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class FacultyPanelProvider extends SchoolPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->schoolPanel($panel)
            ->id('faculty')
            ->path('faculty')
            ->authGuard('faculty')
            ->login(FacultyLogin::class)
            ->profile(EditProfile::class)
            ->homeUrl(fn (): string => FacultyWorkspace::getUrl(panel: 'faculty'))
            ->brandName(fn (): string => 'Faculty Portal · '.app(SchoolTheme::class)->name())
            ->navigationGroups([
                NavigationGroup::make(FacultyPage::CLASS_MANAGEMENT),
                NavigationGroup::make(FacultyPage::STUDENT_PERFORMANCE),
                NavigationGroup::make(FacultyPage::STUDENT_REFERRAL),
            ])
            ->pages([FacultyWorkspace::class, MySupplyRequests::class, PurchaseApprovals::class])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('faculty::styles'))
            ->renderHook(PanelsRenderHook::PAGE_START, fn () => view('filament.birthday-message'), scopes: FacultyWorkspace::class)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn () => view('filament.auth.login-brand'), scopes: FacultyLogin::class)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn () => view('filament.auth.login-footer'), scopes: FacultyLogin::class)
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class, RecordPanelPageVisit::class], isPersistent: true);
    }
}
