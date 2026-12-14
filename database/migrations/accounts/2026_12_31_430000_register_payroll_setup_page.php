<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Payroll Setup page: payroll officer and accountant may change the tables (payroll.setup); they and the school head
 * see the page. As RolesAndPermissionsSeeder grants them.
 */
return new class extends Migration
{
    private const GRANTS = [
        'payroll_officer' => ['payroll.setup', 'page.payroll.setup'],
        'accountant' => ['payroll.setup', 'page.payroll.setup'],
        'school_head' => ['page.payroll.setup'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        Permission::findOrCreate('payroll.setup', 'web');
        Permission::findOrCreate(PageAccess::permission('payroll.setup'), 'web');
        foreach (self::GRANTS as $roleName => $permissions) {
            Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permissions: administrators may have granted them since.
    }
};
