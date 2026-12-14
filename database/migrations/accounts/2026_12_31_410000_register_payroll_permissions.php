<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Payroll permissions (payroll.view / manage / post) and its pages, granted as RolesAndPermissionsSeeder does:
 * payroll officer view + manage and every payroll page; accountant view + post and every page; school head view,
 * Payroll Runs and Remittance Reports.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'payroll_officer' => ['payroll.view', 'payroll.manage'],
        'accountant' => ['payroll.view', 'payroll.post'],
        'school_head' => ['payroll.view'],
    ];

    private const PAGES = [
        'payroll_officer' => ['payroll.runs', 'payroll.pay_items', 'payroll.remittances'],
        'accountant' => ['payroll.runs', 'payroll.pay_items', 'payroll.remittances'],
        'school_head' => ['payroll.runs', 'payroll.remittances'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (['payroll.view', 'payroll.manage', 'payroll.post'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (self::PAGES['payroll_officer'] as $page) {
            Permission::findOrCreate(PageAccess::permission($page), 'web');
        }
        foreach (self::PERMISSIONS as $roleName => $permissions) {
            Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo([
                ...$permissions,
                ...array_map(fn (string $page) => PageAccess::permission($page), self::PAGES[$roleName]),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permissions: administrators may have granted them since.
    }
};
