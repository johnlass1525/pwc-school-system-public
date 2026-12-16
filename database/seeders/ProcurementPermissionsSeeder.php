<?php

namespace Database\Seeders;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Filament\Pages\Procurement;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ProcurementPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['procurement.view', 'procurement.manage'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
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
