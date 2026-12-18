<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Dashboard;
use App\Modules\Accounts\Filament\Pages\LoginActivity;
use App\Modules\Accounts\Filament\SystemAdministrationMenu;
use App\Modules\Accounts\Http\Middleware\RecordPanelPageVisit;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use App\Modules\HR\Filament\Resources\FacultyEvaluations\Pages\ManageFacultyEvaluations;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\CreateFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\EditFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\ListFacultyQuestionnaires;
use App\Modules\Payroll\Filament\Pages\AssetInventory;
use App\Modules\Procurement\Filament\Pages\Procurement;
use App\Providers\AppServiceProvider;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends SchoolPanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $this->schoolPanel($panel)
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)             // username + password
            ->profile(EditProfile::class)     // users change their own username, name, email and password
            ->userMenuItems([
                Action::make('loginActivity')->label('Login Activity')
                    ->icon(Heroicon::OutlinedClock)->url(fn (): string => LoginActivity::getUrl()),
            ])
            ->navigationGroups([
                NavigationGroup::make(FacultyPage::MODULE),
                NavigationGroup::make('Admission'),
                NavigationGroup::make('Enrollment'),
                NavigationGroup::make('Fees & Assessment'),
                NavigationGroup::make('Registrar'),
                NavigationGroup::make('HR'),
                NavigationGroup::make('Edtr')->collapsed(),
                NavigationGroup::make(SecurityMaintenanceResource::GROUP)->collapsed(),
                NavigationGroup::make('Accounting'),
                NavigationGroup::make('Payroll'),
                NavigationGroup::make(AssetInventory::GROUP),
                NavigationGroup::make(Procurement::GROUP),
                NavigationGroup::make(SystemAdministrationMenu::GROUP)->collapsed(),
            ])
            // Teachers see the Faculty Portal pages here too, under the Faculty module (user request 2026-12-18).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('faculty::styles'), scopes: FacultyWorkspace::class)
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('hr::evaluation.panel-style'), scopes: [
                ManageFacultyEvaluations::class, ListFacultyQuestionnaires::class,
                CreateFacultyQuestionnaire::class, EditFacultyQuestionnaire::class,
            ])
            ->renderHook(PanelsRenderHook::PAGE_START, fn () => view('filament.birthday-message'), scopes: Dashboard::class)
            // School branding on the sign-in page.
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn () => view('filament.auth.login-brand'), scopes: Login::class)
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn () => view('filament.auth.login-footer'), scopes: Login::class)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
                FacultyWorkspace::class,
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
