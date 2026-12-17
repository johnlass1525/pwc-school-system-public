<?php

namespace Database\Seeders;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Enums\SupplyReport;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SupplyReportPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SupplyReport::cases() as $report) {
            if ($report->isSummary()) {
                continue;
            }

            $permission = Permission::findOrCreate(PageAccess::permission($report->permissionKey()), 'web');
            $roles = match ($report) {
                SupplyReport::Assets => ['school_head', 'accountant', 'payroll_officer'],
                SupplyReport::Stock, SupplyReport::Movements => ['school_head', 'accountant', 'payroll_officer', 'warehouse_custodian'],
                SupplyReport::WarehouseRequests, SupplyReport::Releases => ['warehouse_custodian', 'procurement_officer'],
                SupplyReport::PurchaseRequests, SupplyReport::Quotations => ['procurement_officer'],
                SupplyReport::Orders, SupplyReport::Deliveries => ['procurement_officer', 'warehouse_custodian'],
            };

            Role::query()->where('guard_name', 'web')->whereIn('name', $roles)
                ->get()->each(fn (Role $role): Role => $role->givePermissionTo($permission));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
