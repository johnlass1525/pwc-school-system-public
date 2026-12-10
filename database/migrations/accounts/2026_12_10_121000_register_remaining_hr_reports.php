<?php

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\PersonnelScreen;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $reports = [
            HrReport::Children, HrReport::Trainings, HrReport::Research, HrReport::Offenses, HrReport::Skills,
            HrReport::Supervisory, HrReport::EmployeeRelations, HrReport::GroupAffiliations,
        ];
        $keys = array_map(fn (HrReport $report): string => 'hr.reports.'.$report->value, $reports);
        $keys[] = PersonnelScreen::Relations->permissionKey();

        DB::transaction(function () use ($keys): void {
            $permissions = array_map(fn (string $key): Permission => Permission::findOrCreate(PageAccess::permission($key), 'web'), $keys);
            Role::query()->where('guard_name', 'web')->whereIn('name', ['super_admin', 'hr_officer'])
                ->get()->each(fn (Role $role) => $role->givePermissionTo($permissions));
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Preserve page grants subsequently assigned by administrators.
    }
};
