<?php

namespace Database\Seeders;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Filament\Pages\AssetInventory;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class WarehousePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['warehouse.view', 'warehouse.request', 'warehouse.manage', 'warehouse.approve_procurement', 'warehouse.process_department_requests', 'warehouse.self_request'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (array_keys(Warehousing::SCREENS) as $screen) {
            Permission::findOrCreate(PageAccess::permission(Warehousing::permissionKey($screen)), 'web');
        }
        $stockHistory = PageAccess::permission(AssetInventory::permissionKey('stock-movements'));
        Permission::findOrCreate($stockHistory, 'web');

        $selfService = PageAccess::permission(MySupplyRequests::PERMISSION);
        Permission::findOrCreate($selfService, 'web');
        $departmentAccess = ['warehouse.view', 'warehouse.request', 'warehouse.self_request', $selfService, ...$this->pages('warehouse-stock', 'department-requests')];
        Role::query()->where('guard_name', 'web')->whereIn('name', [
            'school_head', 'registrar', 'teacher', 'employee', 'cashier', 'accountant', 'hr_officer', 'payroll_officer',
        ])->get()->each(fn (Role $role) => $role->givePermissionTo($departmentAccess));

        Role::findOrCreate('warehouse_custodian', 'web')->givePermissionTo([
            ...$departmentAccess, 'warehouse.manage', ...$this->pages('procurement-requests'), $stockHistory,
        ]);
        Role::findOrCreate('procurement_officer', 'web')->givePermissionTo([
            ...$departmentAccess, 'warehouse.approve_procurement', 'warehouse.process_department_requests',
            ...$this->pages('procurement-requests'),
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return list<string> */
    private function pages(string ...$screens): array
    {
        return array_map(fn (string $screen): string => PageAccess::permission(Warehousing::permissionKey($screen)), $screens);
    }
}
