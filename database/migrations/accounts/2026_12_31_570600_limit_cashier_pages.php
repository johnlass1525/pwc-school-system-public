<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Cashier role: no Admission, Enrollment, Registrar, Curriculum or Payroll pages (RolesAndPermissionsSeeder::
 * ROLE_PAGES_EXCEPT); it keeps Fees & Assessment, own leave and supply requests. Pages given to a user directly stay.
 */
return new class extends Migration
{
    private const MODULES = ['Admission', 'Enrollment', 'Registrar', 'Curriculum', 'Payroll'];

    public function up(): void
    {
        $role = Schema::hasTable('roles') ? Role::query()->where('name', 'cashier')->where('guard_name', 'web')->first() : null;
        if (! $role) {
            return;
        }
        $keys = array_keys(PageAccess::pages());
        $names = array_map(PageAccess::permission(...), array_diff($keys, PageAccess::withoutModules($keys, self::MODULES)));
        $role->permissions()->whereIn('name', $names)->get()->each(fn ($permission) => $role->revokePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $role = Schema::hasTable('roles') ? Role::query()->where('name', 'cashier')->where('guard_name', 'web')->first() : null;
        if (! $role) {
            return;
        }
        $keys = PageAccess::expand(['students.*', 'registrar.*', 'payroll.my_payslips']);
        $role->givePermissionTo(array_map(PageAccess::permission(...), array_diff($keys, PageAccess::withoutModules($keys, self::MODULES))));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
