<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Modules\Accounts\Filament\Pages\LoginActivity;
use App\Modules\Accounts\Filament\SystemAdministrationMenu;
use App\Modules\Accounts\Http\Middleware\RecordPanelPageVisit;
use App\Modules\HR\Filament\Resources\FacultyEvaluations\Pages\ManageFacultyEvaluations;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\CreateFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\EditFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\ListFacultyQuestionnaires;
use App\Providers\AppServiceProvider;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Dashboard;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use App\Support\SchoolTheme;
use Filament\Enums\ThemeMode;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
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
            ->userMenuItems([
                Action::make('loginActivity')->label('Login Activity')
                    ->icon(Heroicon::OutlinedClock)->url(fn (): string => LoginActivity::getUrl()),
            ])
            ->brandName(fn (): string => app(SchoolTheme::class)->name())
            ->brandLogo(fn (): Htmlable => view('filament.branding-logo'))
            ->colors(fn (): array => [
                'primary' => app(SchoolTheme::class)->primary(),
                'gray' => Color::Stone,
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
                NavigationGroup::make('Enrollment'),
                NavigationGroup::make('Registrar'),
                NavigationGroup::make('HR'),
                NavigationGroup::make('Edtr')->collapsed(),
                NavigationGroup::make('Payroll'),
                NavigationGroup::make(SystemAdministrationMenu::GROUP)->collapsed(),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.compact-theme'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('hr::evaluation.panel-style'), scopes: [
                ManageFacultyEvaluations::class, ListFacultyQuestionnaires::class,
                CreateFacultyQuestionnaire::class, EditFacultyQuestionnaire::class,
            ])
            // School branding on the sign-in page.
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn () => view('filament.auth.login-brand'), scopes: Login::class)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn () => view('filament.auth.login-footer'), scopes: Login::class)
            ->favicon(fn (): string => app(SchoolTheme::class)->logoUrl())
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
                RecordPanelPageVisit::class,
            ]);

        // Each module keeps its Filament resources/pages in app/Modules/<Module>/Filament.
        foreach (AppServiceProvider::MODULES as $module) {
            if ($module === 'Faculty') {
                continue;
            }

            $namespace = "App\\Modules\\{$module}\\Filament";

            $panel
                ->discoverResources(in: app_path("Modules/{$module}/Filament/Resources"), for: "{$namespace}\\Resources")
                ->discoverPages(in: app_path("Modules/{$module}/Filament/Pages"), for: "{$namespace}\\Pages");
        }

        return $panel;
    }
}
