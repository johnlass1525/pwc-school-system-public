<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Cross-Enrolee Grade Encoding: a subject taken at another school is kept on an old-record enrollment with
 * the school's name, the subject code and title used there (when they differ from the curriculum subject it credits),
 * the units credited and whether it is an internship / clerkship / cadetship subject. The page is opened by whoever
 * opens Old Student Data Mgmt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->string('taken_at')->nullable()->after('remark');
            $table->string('taken_code', 30)->nullable()->after('taken_at');
            $table->string('taken_title')->nullable()->after('taken_code');
            $table->decimal('credit_earned', 4, 1)->nullable()->after('taken_title');
            $table->boolean('is_internship')->default(false)->after('credit_earned');
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permission = Permission::findOrCreate(PageAccess::permission('registrar.cross_enrolee_grades'), 'web');
        Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.old_student_data'))->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->dropColumn(['taken_at', 'taken_code', 'taken_title', 'credit_earned', 'is_internship']);
        });
    }
};
