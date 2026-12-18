<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $permissions = array_map(
                fn (string $key): Permission => Permission::findOrCreate(PageAccess::permission($key), 'web'),
                ['hr.security-maintenance.personal-data', 'hr.security-maintenance.201-file', 'hr.security-maintenance.dtr'],
            );

            Role::query()->where('guard_name', 'web')->whereIn('name', ['super_admin', 'hr_officer'])
                ->get()->each(fn (Role $role) => $role->givePermissionTo($permissions));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve grants subsequently assigned by administrators.
    }
};
