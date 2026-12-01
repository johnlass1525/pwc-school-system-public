<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Providers\AppServiceProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Dashboard;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use App\Support\SchoolTheme;
use Filament\Enums\ThemeMode;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)             // username + password
            ->profile(EditProfile::class)     // users change their own username, name, email and password
            ->brandName(config('app.name'))
            // School theme: maroon + warm gray, light mode by default (users can still switch in the user menu).
            ->colors([
                'primary' => SchoolTheme::maroon(),
                'gray' => SchoolTheme::gray(),
                'info' => Color::Slate,
            ])
            ->defaultThemeMode(ThemeMode::Light)
            // Compact sidebar: narrower, collapsible to icons, setup groups folded by default.
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups()
            ->navigationGroups([
                NavigationGroup::make('Admission'),
                NavigationGroup::make('Fees & Assessment'),
                NavigationGroup::make('Fee maintenance')->collapsed(),
                NavigationGroup::make('Registrar'),
                NavigationGroup::make('Registrar setup')->collapsed(),
                NavigationGroup::make('HR'),
                NavigationGroup::make('HR setup')->collapsed(),
                NavigationGroup::make('Payroll'),
                NavigationGroup::make('Settings')->collapsed(),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.compact-theme'))
            // School-branded sign-in page (maroon, PWC seal), only on the login screen.
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn () => view('filament.auth.login-brand'), scopes: Login::class)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn () => view('filament.auth.login-footer'), scopes: Login::class)
            ->favicon(asset('images/school-logo.png'))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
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
            ->authMiddleware([
                Authenticate::class,
            ]);

        // Each module keeps its Filament resources/pages in app/Modules/<Module>/Filament.
        foreach (AppServiceProvider::MODULES as $module) {
            $namespace = "App\\Modules\\{$module}\\Filament";

            $panel
                ->discoverResources(in: app_path("Modules/{$module}/Filament/Resources"), for: "{$namespace}\\Resources")
                ->discoverPages(in: app_path("Modules/{$module}/Filament/Pages"), for: "{$namespace}\\Pages");
        }

        return $panel;
    }
}
