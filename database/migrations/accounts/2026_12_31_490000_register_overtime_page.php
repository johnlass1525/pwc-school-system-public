<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Payroll > Overtime page: payroll officer and accountant (who enter it with payroll.manage / see it) and the school
 * head see the page. As RolesAndPermissionsSeeder grants them.
 */
return new class extends Migration
{
    private const ROLES = ['payroll_officer', 'accountant', 'school_head'];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permission = Permission::findOrCreate(PageAccess::permission('payroll.overtime'), 'web');
        foreach (self::ROLES as $roleName) {
            Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permission: administrators may have granted it since.
    }
};
