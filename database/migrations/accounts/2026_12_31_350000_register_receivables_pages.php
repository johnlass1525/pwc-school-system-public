<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fees & Assessment > Receivables pages. Accountants get all; cashiers the collection follow-up pages (balances,
 * statements, promissory notes); the school head the summary, balances and promissory notes (as
 * RolesAndPermissionsSeeder::ROLE_PAGES).
 */
return new class extends Migration
{
    private const GRANTS = [
        'accountant' => ['fees.receivables_summary', 'fees.students_with_balances', 'fees.statements', 'fees.promissory_monitoring'],
        'cashier' => ['fees.students_with_balances', 'fees.statements', 'fees.promissory_monitoring'],
        'school_head' => ['fees.receivables_summary', 'fees.students_with_balances', 'fees.promissory_monitoring'],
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
