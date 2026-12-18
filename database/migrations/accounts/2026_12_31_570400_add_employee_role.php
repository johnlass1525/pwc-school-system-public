<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Faculty (teacher role) in Administration also lose the Curriculum pages, and a new Employee role gets what a teacher
 * has there: own leave, My Payslips and My Supply Requests (the teacher's permissions without its student, registrar
 * and grading ones). User decision 2026-12-16.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }
        $teacher = Role::query()->where('name', 'teacher')->where('guard_name', 'web')->first();
        if ($teacher) {
            $keys = array_keys(PageAccess::pages());
            $curriculum = array_map(PageAccess::permission(...), array_diff($keys, PageAccess::withoutModules($keys, ['Curriculum'])));
            $teacher->permissions()->whereIn('name', $curriculum)->get()->each(fn ($permission) => $teacher->revokePermissionTo($permission));
        }

        $employee = Role::findOrCreate('employee', 'web');
        if ($teacher) {
            $employee->syncPermissions($teacher->permissions()->get()
                ->reject(fn ($permission) => str_starts_with($permission->name, 'students.') || str_starts_with($permission->name, 'registrar.')));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::query()->where('name', 'employee')->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
