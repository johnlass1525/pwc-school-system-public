<?php

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Pages\EdtrZoning;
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
                fn (string $screen): Permission => Permission::findOrCreate(PageAccess::permission(EdtrZoning::permissionKey($screen)), 'web'),
                array_keys(EdtrZoning::SCREENS),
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
