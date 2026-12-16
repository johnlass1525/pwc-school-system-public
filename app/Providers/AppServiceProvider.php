<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Accounts\Services\AccountActivity;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounting\Services\BooksPostingService;
use App\Modules\Accounting\Support\BooksEvents;
use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Models\FacultyQuestionnaire;
use App\Modules\HR\Models\LeaveRequest;
use App\Support\Filament\SchoolNavigation;
use App\Support\SchoolTheme;
use Composer\InstalledVersions;
use Filament\Navigation\NavigationManager;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Module folders under app/Modules and database/migrations/<module>.
     */
    public const MODULES = ['Students', 'Registrar', 'HR', 'Payroll', 'Accounting', 'Accounts', 'Faculty', 'Procurement'];

    public function register(): void
    {
        $this->app->scoped(SchoolTheme::class);
        $this->app->scoped(SystemParameters::class);
        $this->app->scoped(BooksPostingService::class); // one queue of sources to post per request
        $this->app->scoped(NavigationManager::class, SchoolNavigation::class);
    }

    public function boot(): void
    {
        // Migrations are grouped per module: database/migrations/<module>/
        $this->loadMigrationsFrom(array_map(
            fn (string $module) => database_path('migrations/'.strtolower($module)),
            self::MODULES,
        ));

        // Module views: app/Modules/<Module>/Resources/views, used as "<module>::view.name".
        foreach (self::MODULES as $module) {
            $this->loadViewsFrom(app_path("Modules/{$module}/Resources/views"), strtolower($module));
        }

        $this->loadViewsFrom(InstalledVersions::getInstallPath('filament/filament').'/resources/views', 'filament-panels-stock');

        // HRD-only evaluation access and leave decisions use their model policies.
        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            $subject = $arguments[0] ?? null;

            if ($subject === FacultyEvaluation::class || $subject instanceof FacultyEvaluation
                || $subject === FacultyQuestionnaire::class || $subject instanceof FacultyQuestionnaire
                || (in_array($ability, ['approve', 'reject'], true) && $subject instanceof LeaveRequest)) {
                return null;
            }

            return $user->hasRole('super_admin') ? true : null;
        });

        // Books of accounts: assessments, ORs and fee adjustments post to the general journal automatically.
        BooksEvents::register();

        // Shown as "Last sign-in" on User accounts.
        Event::listen(Login::class, function (Login $event): void {
            $activity = app(AccountActivity::class);
            if ($event->user instanceof User) {
                app(AccountService::class)->recordLogin($event->user);
                $activity->recordSignIn($event->user);
            }

            $activity->pruneAfterLogin();
        });
    }
}
