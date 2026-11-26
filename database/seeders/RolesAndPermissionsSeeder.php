<?php

namespace Database\Seeders;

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
    ];

    /** @var array<string, array<int, string>> role => permissions ("students.*" = all in module) */
    public const ROLES = [
        'super_admin' => [],
        'registrar' => ['students.*', 'registrar.*'],
        'teacher' => ['students.view', 'registrar.view', 'registrar.grades'],
        'cashier' => ['students.view', 'registrar.view'],
        'accountant' => ['students.view', 'registrar.view'],
        'hr_officer' => [],
        'payroll_officer' => [],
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
    }
}
