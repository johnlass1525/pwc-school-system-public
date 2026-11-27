<?php

namespace Database\Seeders;

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles and permissions for every module. Safe to re-run: it only adds what is missing.
 * Permission names are "<module>.<action>". super_admin bypasses all checks (see AppServiceProvider).
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /** @var array<string, array<int, string>> */
    public const PERMISSIONS = [
        'students' => ['view', 'create', 'update', 'delete'],
        // view: see enrollments, sections, setup; setup: school years, grade levels, programs,
        // subjects, curriculum, sections; enroll: enroll/withdraw/change load; grades: encode grades
        // and print report cards; documents: issue transcripts and certificates
        'registrar' => ['view', 'setup', 'enroll', 'grades', 'documents'],
        // view: employee list and 201 files (no IDs/pay); manage: hire, edit, contracts, pay, IDs, setup;
        // approve_leave: approve/reject others' leave; attendance: import and edit attendance;
        // file_own_leave: staff linked to an employee record file their own leave
        'hr' => ['view', 'manage', 'approve_leave', 'attendance', 'file_own_leave'],
        // manage: create login accounts, set roles, reset passwords, deactivate
        // (no role has it by default; super admins always can)
        'accounts' => ['manage'],
    ];

    /** @var array<string, array<int, string>> role => permissions ("students.*" = all in module) */
    public const ROLES = [
        'super_admin' => [],
        'school_head' => ['students.view', 'registrar.view', 'hr.view', 'hr.approve_leave', 'hr.file_own_leave'],
        'registrar' => ['students.*', 'registrar.*', 'hr.file_own_leave'],
        'teacher' => ['students.view', 'registrar.view', 'registrar.grades', 'hr.file_own_leave'],
        'cashier' => ['students.view', 'registrar.view', 'hr.file_own_leave'],
        'accountant' => ['students.view', 'registrar.view', 'hr.file_own_leave'],
        'hr_officer' => ['hr.*'],
        'payroll_officer' => ['hr.view', 'hr.attendance', 'hr.file_own_leave'],
    ];

    /**
     * role => pages it opens (keys of PageAccess::PAGES; "registrar.*" = every Registrar page).
     * What a role can do on a page still comes from ROLES above.
     *
     * @var array<string, array<int, string>>
     */
    public const ROLE_PAGES = [
        'school_head' => ['students.*', 'registrar.*', 'hr.*'],
        'registrar' => ['students.*', 'registrar.*', 'hr.leave_requests'],
        'teacher' => ['students.*', 'registrar.*', 'hr.leave_requests'],
        'cashier' => ['students.*', 'registrar.*', 'hr.leave_requests'],
        'accountant' => ['students.*', 'registrar.*', 'hr.leave_requests'],
        'hr_officer' => ['hr.*'],
        'payroll_officer' => ['hr.*'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $module => $actions) {
            foreach ($actions as $action) {
                Permission::findOrCreate("{$module}.{$action}", 'web');
            }
        }

        foreach (self::ROLES as $roleName => $grants) {
            $role = Role::findOrCreate($roleName, 'web');

            $names = collect($grants)->flatMap(function (string $grant) {
                if (str_ends_with($grant, '.*')) {
                    $module = substr($grant, 0, -2);

                    return collect(self::PERMISSIONS[$module] ?? [])->map(fn ($a) => "{$module}.{$a}");
                }

                return [$grant];
            });

            $role->givePermissionTo($names->all());
        }

        // Page access ("page.<key>"): every page needs its own permission.
        foreach (array_keys(PageAccess::PAGES) as $key) {
            Permission::findOrCreate(PageAccess::permission($key), 'web');
        }
        foreach (self::ROLE_PAGES as $roleName => $patterns) {
            Role::findByName($roleName, 'web')->givePermissionTo(
                array_map(PageAccess::permission(...), PageAccess::expand($patterns))
            );
        }
    }
}
