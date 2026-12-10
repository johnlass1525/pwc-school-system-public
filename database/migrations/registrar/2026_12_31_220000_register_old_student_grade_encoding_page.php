<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Old Student Data Mgmt > Grade Encoding: its own page access, given to whoever opens Old Student Data Mgmt. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permission = Permission::findOrCreate(PageAccess::permission('registrar.old_student_grade_encoding'), 'web');
        Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.old_student_data'))->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the page permission: administrators may have granted it since.
    }
};
