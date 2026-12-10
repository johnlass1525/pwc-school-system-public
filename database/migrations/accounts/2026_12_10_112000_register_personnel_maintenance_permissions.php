<?php

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\PersonnelScreen;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissions = array_map(
            fn (PersonnelScreen $screen): Permission => Permission::findOrCreate(PageAccess::permission($screen->permissionKey()), 'web'),
            PersonnelScreen::cases(),
        );

        Role::query()->where('guard_name', 'web')
            ->whereIn('name', ['super_admin', 'hr_officer'])
            ->get()->each(fn (Role $role) => $role->givePermissionTo($permissions));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Administrators may have granted these permissions after rollout.
    }
};
