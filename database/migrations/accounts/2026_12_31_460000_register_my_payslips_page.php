<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * My Payslips (employee self-service): every staff role may see its own posted payslips (payroll.own_payslips) and
 * open the page, as RolesAndPermissionsSeeder grants them.
 */
return new class extends Migration
{
    private const ROLES = ['school_head', 'registrar', 'teacher', 'cashier', 'accountant', 'hr_officer', 'payroll_officer'];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissions = ['payroll.own_payslips', PageAccess::permission('payroll.my_payslips')];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (self::ROLES as $roleName) {
            Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permissions: administrators may have granted them since.
    }
};
