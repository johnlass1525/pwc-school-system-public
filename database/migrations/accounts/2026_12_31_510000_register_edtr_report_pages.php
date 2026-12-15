<?php

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EdtrReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $permissions = [];
            foreach (EdtrReport::cases() as $report) {
                if (! $report->dtrFormat()) {
                    $permissions[$report->value] = Permission::findOrCreate(PageAccess::permission($report->permissionKey()), 'web');
                }
            }

            Role::query()->where('guard_name', 'web')->where('name', 'super_admin')->first()?->givePermissionTo(array_values($permissions));
            unset($permissions[EdtrReport::Deductions->value]);
            Role::query()->where('guard_name', 'web')->where('name', 'hr_officer')->first()?->givePermissionTo(array_values($permissions));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve grants subsequently assigned by administrators.
    }
};
