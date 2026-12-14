<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Admission menu (old system's admission menu): its new pages are opened by whoever opens Registration & student
 * records (the pages still check students.view / create / update).
 */
return new class extends Migration
{
    private const PAGES = [
        'students.courses_offered', 'students.courses_curriculum', 'students.courses_fees', 'students.accredited_schools',
        'students.picture', 'students.old_student', 'students.recruitment_info',
        'students.search', 'students.temporary', 'students.old_progress', 'students.recruitment_listing',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::PAGES as $page) {
            $permission = Permission::findOrCreate(PageAccess::permission($page), 'web');
            Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', PageAccess::permission('students.students')))->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the page permissions: administrators may have granted them since.
    }
};
