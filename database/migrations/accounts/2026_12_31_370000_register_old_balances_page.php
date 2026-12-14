<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fees & Assessment > Receivables > Old Balances (import of the old system's balances), for accountants (who have
 * fees.* in RolesAndPermissionsSeeder::ROLE_PAGES). Administrators open every page.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permission = Permission::findOrCreate(PageAccess::permission('fees.old_balances'), 'web');
        Role::query()->where('name', 'accountant')->where('guard_name', 'web')->first()?->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permission: administrators may have granted it since.
    }
};
