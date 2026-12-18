<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Faculty (teacher role) in the administration panel: the role no longer opens the Admission, Enrollment and Registrar
 * pages (RolesAndPermissionsSeeder::ROLE_PAGES_EXCEPT); the dashboard widgets about them go with them. Pages given to a
 * user directly stay.
 */
return new class extends Migration
{
    private const MODULES = ['Admission', 'Enrollment', 'Registrar'];

    public function up(): void
    {
        $role = Schema::hasTable('roles') ? Role::query()->where('name', 'teacher')->where('guard_name', 'web')->first() : null;
        if (! $role) {
            return;
        }

        $keys = array_keys(PageAccess::pages());
        $removed = array_diff($keys, PageAccess::withoutModules($keys, self::MODULES));
        $names = array_map(PageAccess::permission(...), $removed);
        $role->permissions()->whereIn('name', $names)->get()->each(fn ($permission) => $role->revokePermissionTo($permission));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $role = Schema::hasTable('roles') ? Role::query()->where('name', 'teacher')->where('guard_name', 'web')->first() : null;
        if (! $role) {
            return;
        }

        $keys = PageAccess::expand(['students.*', 'registrar.*']);
        $role->givePermissionTo(array_map(PageAccess::permission(...), array_diff($keys, PageAccess::withoutModules($keys, self::MODULES))));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
