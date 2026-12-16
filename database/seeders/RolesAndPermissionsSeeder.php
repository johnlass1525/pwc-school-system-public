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
        // critical: change the school record (student ID, entry status, year level, course, regularity)
        'students' => ['view', 'create', 'update', 'delete', 'critical'],
        // view: see enrollments, sections, setup; setup: school years, grade levels, programs,
        // subjects, curriculum, sections; enroll: enroll/withdraw/change load; grades: encode grades
        // and print report cards; documents: issue transcripts and certificates
        'registrar' => ['view', 'setup', 'enroll', 'grades', 'documents', 'verify_grades'],
        // view: employee list and 201 files (no IDs/pay); manage: hire, edit, contracts, pay, IDs, setup;
        // approve_leave: approve/reject others' leave; attendance: import and edit attendance;
        // file_own_leave: staff linked to an employee record file their own leave
        'hr' => ['view', 'manage', 'approve_leave', 'attendance', 'file_own_leave', 'evaluate'],
        // manage: create login accounts, set roles, reset passwords, deactivate
        // (no role has it by default; super admins always can)
        'accounts' => ['manage', 'branding', 'parameters'],
        // Fees & Assessment. view: assessments, ledgers, receipts, collection; setup: fee maintenance;
        // assess: assess enrollments; collect: take payments and re-print ORs; adjust: discounts,
        // scholarships, charges, refunds; cancel: cancel ORs; promissory: file promissory notes
        'fees' => ['view', 'setup', 'assess', 'collect', 'adjust', 'cancel', 'promissory', 'modify'],
        // Accounting books. view: chart of accounts, general journal, ledger and statements;
        // manage: add / change accounts, post and reverse manual journal entries
        'books' => ['view', 'manage'],
        // Payroll. view: runs, payslips, remittance reports; manage: generate, recompute, adjust, pay items;
        // post: post a payroll to the books and reopen it
        // setup: change the contribution and tax tables (Payroll Setup)
        // own_payslips: an employee sees their own posted payslips (My Payslips)
        'payroll' => ['view', 'manage', 'post', 'setup', 'own_payslips'],
    ];

    /** @var array<string, array<int, string>> role => permissions ("students.*" = all in module) */
    public const ROLES = [
        'super_admin' => [],
        'school_head' => ['students.view', 'registrar.view', 'hr.view', 'hr.approve_leave', 'hr.file_own_leave', 'fees.view', 'books.view', 'payroll.view', 'payroll.own_payslips'],
        'registrar' => ['students.*', 'registrar.*', 'hr.file_own_leave', 'fees.view', 'fees.assess', 'payroll.own_payslips'],
        'teacher' => ['students.view', 'registrar.view', 'registrar.grades', 'hr.file_own_leave', 'payroll.own_payslips'],
        'cashier' => ['students.view', 'registrar.view', 'hr.file_own_leave', 'fees.view', 'fees.collect', 'fees.promissory', 'payroll.own_payslips'],
        'accountant' => ['students.view', 'registrar.view', 'hr.file_own_leave', 'fees.*', 'books.*', 'payroll.view', 'payroll.post', 'payroll.setup', 'payroll.own_payslips'],
        'hr_officer' => ['hr.*', 'payroll.own_payslips'],
        'payroll_officer' => ['hr.view', 'hr.attendance', 'hr.file_own_leave', 'payroll.view', 'payroll.manage', 'payroll.setup', 'payroll.own_payslips'],
    ];

    /**
     * Role => pages it opens ("registrar.*" matches every Registrar page).
     * What a role can do on a page still comes from ROLES above.
     *
     * @var array<string, array<int, string>>
     */
    public const ROLE_PAGES = [
        'school_head' => ['students.*', 'registrar.*', 'hr.*', 'fees.assessment', 'fees.ledger', 'fees.collection', 'fees.collection_summary', 'fees.collections_by_fee_type', 'fees.discounts_report', 'fees.receivables_summary', 'fees.students_with_balances', 'fees.promissory_monitoring', 'books.*', 'payroll.runs', 'payroll.overtime', 'payroll.run_reports', 'payroll.remittances', 'payroll.loans', 'payroll.pay_history', 'payroll.thirteenth_month', 'payroll.inventory.*', 'payroll.setup', 'payroll.my_payslips'],
        'registrar' => ['students.*', 'registrar.*', 'accounts.student_password', 'hr.leave_requests', 'hr.leave_summary', 'fees.assessment', 'fees.ledger', 'payroll.my_payslips'],
        'teacher' => ['students.*', 'registrar.*', 'hr.leave_requests', 'hr.leave_summary', 'payroll.my_payslips'],
        'cashier' => ['students.*', 'registrar.*', 'hr.leave_requests', 'hr.leave_summary', 'fees.assessment', 'fees.payment', 'fees.installment_fees', 'fees.other_school_fees', 'fees.promissory_notes', 'fees.receipts', 'fees.ledger', 'fees.collection', 'fees.collection_summary', 'fees.or_register', 'fees.students_with_balances', 'fees.statements', 'fees.promissory_monitoring', 'payroll.my_payslips'],
        'accountant' => ['students.*', 'registrar.*', 'hr.leave_requests', 'hr.leave_summary', 'fees.*', 'books.*', 'payroll.*'],
        'hr_officer' => ['hr.*', 'accounts.personnel_profile', 'payroll.my_payslips'],
        'payroll_officer' => ['hr.*', 'payroll.*'],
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
        foreach (array_keys(PageAccess::pages()) as $key) {
            Permission::findOrCreate(PageAccess::permission($key), 'web');
        }
        foreach (self::ROLE_PAGES as $roleName => $patterns) {
            Role::findByName($roleName, 'web')->givePermissionTo(
                array_map(PageAccess::permission(...), PageAccess::expand($patterns))
            );
        }

        $this->call([WarehousePermissionsSeeder::class, ProcurementPermissionsSeeder::class, SupplyReportPermissionsSeeder::class]);
    }
}
