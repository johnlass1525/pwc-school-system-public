<?php

namespace Database\Seeders;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Filament\Pages\Procurement;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ProcurementPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['procurement.view', 'procurement.manage', PurchaseApprovalService::ACCOUNTING_PERMISSION] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findOrCreate('accountant', 'web')->givePermissionTo(PurchaseApprovalService::ACCOUNTING_PERMISSION);
        $pages = [];
        foreach (array_keys(Procurement::SCREENS) as $screen) {
            $pages[$screen] = PageAccess::permission(Procurement::permissionKey($screen));
            Permission::findOrCreate($pages[$screen], 'web');
        }

        $canvassing = PageAccess::permission(Canvassing::PERMISSION);
        Permission::findOrCreate($canvassing, 'web');
        Role::findByName('procurement_officer', 'web')->givePermissionTo([
            'procurement.view', 'procurement.manage', $canvassing, ...array_values($pages),
        ]);
        Role::findByName('warehouse_custodian', 'web')->givePermissionTo([
            'procurement.view', $pages['purchase-orders'], $pages['deliveries'],
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
