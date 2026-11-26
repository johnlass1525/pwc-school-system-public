<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Module folders under app/Modules and database/migrations/<module>.
     */
    public const MODULES = ['Students', 'Registrar', 'HR', 'Payroll', 'Accounting'];

    public function register(): void
    {
        //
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

        // Super admins pass every policy check.
        Gate::before(fn ($user) => $user->hasRole('super_admin') ? true : null);
    }
}
