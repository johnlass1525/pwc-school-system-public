<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Accounting books: books.view / books.manage and the pages of the Accounting menu. Accountants get everything;
 * the school head views (as RolesAndPermissionsSeeder).
 */
return new class extends Migration
{
    private const PAGES = ['books.chart', 'books.journal', 'books.ledger', 'books.trial_balance', 'books.income_statement', 'books.balance_sheet'];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $view = Permission::findOrCreate('books.view', 'web');
        $manage = Permission::findOrCreate('books.manage', 'web');
        $pages = array_map(fn (string $key) => Permission::findOrCreate(PageAccess::permission($key), 'web'), self::PAGES);

        if ($accountant = Role::query()->where('name', 'accountant')->where('guard_name', 'web')->first()) {
            $accountant->givePermissionTo([$view, $manage, ...$pages]);
        }
        if ($head = Role::query()->where('name', 'school_head')->where('guard_name', 'web')->first()) {
            $head->givePermissionTo([$view, ...$pages]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the permissions: administrators may have granted them since.
    }
};
