<?php

namespace Database\Seeders;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Procurement\Filament\Pages\PurchaseApprovals;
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
        'employee' => ['hr.file_own_leave', 'payroll.own_payslips'],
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
        'school_head' => ['students.*', 'registrar.*', 'hr.*', 'fees.assessment', 'fees.advising_assessment', 'fees.ledger', 'fees.collection', 'fees.collection_summary', 'fees.collections_by_fee_type', 'fees.discounts_report', 'fees.receivables_summary', 'fees.students_with_balances', 'fees.promissory_monitoring', 'books.*', 'payroll.runs', 'payroll.overtime', 'payroll.run_reports', 'payroll.remittances', 'payroll.loans', 'payroll.pay_history', 'payroll.thirteenth_month', 'payroll.inventory.*', 'payroll.setup', 'payroll.my_payslips'],
        'registrar' => ['students.*', 'registrar.*', 'accounts.student_password', 'hr.leave_requests', 'hr.leave_summary', 'fees.assessment', 'fees.advising_assessment', 'fees.ledger', 'payroll.my_payslips'],
        'teacher' => ['students.*', 'registrar.*', 'hr.leave_requests', 'hr.leave_summary', 'payroll.my_payslips'],
        'employee' => ['hr.leave_requests', 'hr.leave_summary', 'payroll.my_payslips'],
        'cashier' => ['students.*', 'registrar.*', 'hr.leave_requests', 'hr.leave_summary', 'fees.assessment', 'fees.payment', 'fees.installment_fees', 'fees.other_school_fees', 'fees.promissory_notes', 'fees.receipts', 'fees.ledger', 'fees.collection', 'fees.collection_summary', 'fees.or_register', 'fees.students_with_balances', 'fees.statements', 'fees.promissory_monitoring', 'payroll.my_payslips'],
        'accountant' => ['students.*', 'registrar.*', 'hr.leave_requests', 'hr.leave_summary', 'fees.*', 'books.*', 'payroll.*'],
        'hr_officer' => ['hr.*', 'accounts.personnel_profile', 'payroll.my_payslips'],
        'payroll_officer' => ['hr.*', 'payroll.*'],
    ];

    /**
     * Modules (menu groups and their sub-groups) a role's pages leave out, though its patterns match them. Faculty
     * (teacher) accounts signing in to the administration panel don't see Admission, Enrollment, Registrar or
     * Curriculum: they work in the faculty portal (user decision 2026-12-16). The Employee role gets the same
     * self-service pages (own leave, My Payslips, My Supply Requests). Cashiers keep Fees & Assessment, their leave and
     * supply requests, without Admission, Enrollment, Registrar, Curriculum or Payroll; accountants keep Fees, Accounting
     * and Payroll without Admission, Enrollment, Registrar or Curriculum (user decision 2026-12-17).
     *
     * @var array<string, array<int, string>>
     */
    public const ROLE_PAGES_EXCEPT = [
        'teacher' => ['Admission', 'Enrollment', 'Registrar', 'Curriculum'],
        'cashier' => ['Admission', 'Enrollment', 'Registrar', 'Curriculum', 'Payroll'],
        'accountant' => ['Admission', 'Enrollment', 'Registrar', 'Curriculum'],
    ];

    /**
     * Every role (but super admin, who opens everything) has the staff self-service pages: filing their own leave, the
     * leave summary and My Payslips, with what they need (user decision 2026-12-17).
     */
    public const SELF_SERVICE_PAGES = ['hr.leave_requests', 'hr.leave_summary', 'payroll.my_payslips'];

    public const SELF_SERVICE_PERMISSIONS = ['hr.file_own_leave', 'payroll.own_payslips'];

    /** @return array<int, string> page keys a role opens */
    public static function rolePages(string $roleName): array
    {
        $pages = PageAccess::withoutModules(PageAccess::expand(self::ROLE_PAGES[$roleName] ?? []), self::ROLE_PAGES_EXCEPT[$roleName] ?? []);

        return array_values(array_unique([...$pages, ...self::SELF_SERVICE_PAGES]));
    }

    /** Gives every role but super admin the self-service pages and permissions. */
    public static function giveSelfService(): void
    {
        $names = [...self::SELF_SERVICE_PERMISSIONS, ...array_map(PageAccess::permission(...), self::SELF_SERVICE_PAGES)];
        foreach ($names as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Role::query()->where('guard_name', 'web')->where('name', '!=', 'super_admin')->get()
            ->each(fn (Role $role) => $role->givePermissionTo($names));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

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
        foreach (array_keys(self::ROLE_PAGES) as $roleName) {
            Role::findByName($roleName, 'web')->givePermissionTo(array_map(PageAccess::permission(...), self::rolePages($roleName)));
        }

        $this->call([WarehousePermissionsSeeder::class, ProcurementPermissionsSeeder::class, SupplyReportPermissionsSeeder::class]);
        self::giveSelfService();

        // Purchase Approvals: the roles that approve purchases (accounting or procurement) get its page.
        $approvals = Permission::findOrCreate(PageAccess::permission(PurchaseApprovals::PERMISSION), 'web');
        Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->whereIn('name', ['procurement.approve_accounting', 'warehouse.approve_procurement']))
            ->get()->each(fn (Role $role) => $role->givePermissionTo($approvals));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
