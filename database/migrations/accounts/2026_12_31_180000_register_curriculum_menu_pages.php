<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Curriculum dropdown (old system's CURRICULUM menu): its new pages are opened by whoever opens Courses
 * Curriculum or Subject Maintenance.
 */
return new class extends Migration
{
    /** @var array<string, string> new page => the page whose roles also get it */
    private const PAGES = [
        'registrar.subjects_without_credit_unit' => 'page.registrar.subjects',
        'registrar.copy_delete_curriculum' => 'page.registrar.curricula',
        'registrar.course_offering_subject' => 'page.registrar.curricula',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (self::PAGES as $page => $like) {
            $permission = Permission::findOrCreate(PageAccess::permission($page), 'web');
            Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', $like))->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep the page permissions: administrators may have granted them since.
    }
};
