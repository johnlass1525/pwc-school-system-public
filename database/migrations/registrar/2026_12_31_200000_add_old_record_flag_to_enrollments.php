<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Old Student Data Mgmt: grades of terms taken before this system are kept as completed enrollments marked
 * is_old_record (no sections, fees or grade sheets), so the checklist, transcript and graduation check count them.
 * The page is opened by whoever opens Issued documents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->boolean('is_old_record')->default(false)->after('status')->index();
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permission = Permission::findOrCreate(PageAccess::permission('registrar.old_student_data'), 'web');
        Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.issued_documents'))->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropIndex(['is_old_record']);
            $table->dropColumn('is_old_record');
        });
    }
};
