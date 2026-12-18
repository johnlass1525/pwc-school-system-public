<?php

use App\Modules\Accounts\Support\PageAccess;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Accountant role: no Admission, Enrollment, Registrar or Curriculum pages. Every role but super admin: the leave
 * application, leave summary and My Payslips pages (cashiers get My Payslips back). User decision 2026-12-17.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }
        $accountant = Role::query()->where('name', 'accountant')->where('guard_name', 'web')->first();
        if ($accountant) {
            $keys = array_keys(PageAccess::pages());
            $names = array_map(PageAccess::permission(...), array_diff($keys, PageAccess::withoutModules($keys, RolesAndPermissionsSeeder::ROLE_PAGES_EXCEPT['accountant'])));
            $accountant->permissions()->whereIn('name', $names)->get()->each(fn ($permission) => $accountant->revokePermissionTo($permission));
        }
        RolesAndPermissionsSeeder::giveSelfService();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the pages: removing them could take away what an administrator gave since.
    }
};
