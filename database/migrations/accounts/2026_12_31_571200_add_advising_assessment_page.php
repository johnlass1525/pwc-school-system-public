<?php

use App\Models\User;
use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * User accounts get an Assessment page under Enrollment > Advising & Scheduling (the Assessment link after Advise a
 * student), apart from the one under Fees & Assessment. Who sees that link now keeps it: every role and user with
 * both Assessment and Advise a student. User request 2026-12-18.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $page = Permission::findOrCreate(PageAccess::permission(Assessment::ADVISING_PAGE), 'web');
        $needs = [PageAccess::permission(Assessment::PAGE), PageAccess::permission('registrar.enrollments')];

        Role::query()->where('guard_name', 'web')->with('permissions')->get()
            ->filter(fn (Role $role): bool => $role->permissions->pluck('name')->intersect($needs)->count() === count($needs))
            ->each(fn (Role $role) => $role->givePermissionTo($page));
        User::query()->with('permissions')->get()
            ->filter(fn (User $user): bool => $user->permissions->pluck('name')->intersect($needs)->count() === count($needs))
            ->each(fn (User $user) => $user->givePermissionTo($page));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permission: administrators may have changed it since.
    }
};
