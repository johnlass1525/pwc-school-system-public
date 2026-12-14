<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fees & Assessment > Collections report pages. Accountants get all; cashiers the summary and OR register; the
 * school head the summary, by fee type and discounts (as RolesAndPermissionsSeeder::ROLE_PAGES).
 */
return new class extends Migration
{
    private const GRANTS = [
        'accountant' => ['fees.collection_summary', 'fees.collections_by_fee_type', 'fees.or_register', 'fees.discounts_report'],
        'cashier' => ['fees.collection_summary', 'fees.or_register'],
        'school_head' => ['fees.collection_summary', 'fees.collections_by_fee_type', 'fees.discounts_report'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::GRANTS['accountant'] as $page) {
            Permission::findOrCreate(PageAccess::permission($page), 'web');
        }
        foreach (self::GRANTS as $roleName => $pages) {
            Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()
                ?->givePermissionTo(array_map(fn (string $page) => PageAccess::permission($page), $pages));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permissions: administrators may have granted them since.
    }
};
