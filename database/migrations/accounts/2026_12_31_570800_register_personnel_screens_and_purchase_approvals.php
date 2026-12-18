<?php

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Pages\Personnel;
use App\Modules\Procurement\Filament\Pages\PurchaseApprovals;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * User accounts list every page: the HR > Personnel screens (201 File, Manage Team, Contact Info, Exit Interview /
 * Separation, Upload Employee Picture, Salary/Benefits/Incentives Mgmt) and Procurement > Purchase Approvals get their
 * own pages. Who opened them before keeps them: the Personnel screens go to every role and user with Personal Data
 * (hr.employees); Purchase Approvals to every role and user with an approval permission. User request 2026-12-17.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $screens = collect(Personnel::SCREEN_PAGES)->map(fn (string $screen) => Permission::findOrCreate(PageAccess::permission(Personnel::permissionKey($screen)), 'web'));
        $approvals = Permission::findOrCreate(PageAccess::permission(PurchaseApprovals::PERMISSION), 'web');
        $employees = PageAccess::permission('hr.employees');
        $approve = ['procurement.approve_accounting', 'warehouse.approve_procurement'];

        Role::query()->where('guard_name', 'web')->with('permissions')->get()->each(function (Role $role) use ($screens, $approvals, $employees, $approve) {
            $names = $role->permissions->pluck('name');
            if ($names->contains($employees)) {
                $role->givePermissionTo($screens->all());
            }
            if ($names->intersect($approve)->isNotEmpty()) {
                $role->givePermissionTo($approvals);
            }
        });
        User::query()->with('permissions')->get()->each(function (User $user) use ($screens, $approvals, $employees, $approve) {
            $names = $user->permissions->pluck('name');
            if ($names->contains($employees)) {
                $user->givePermissionTo($screens->all());
            }
            if ($names->intersect($approve)->isNotEmpty()) {
                $user->givePermissionTo($approvals);
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permissions: administrators may have changed them since.
    }
};
