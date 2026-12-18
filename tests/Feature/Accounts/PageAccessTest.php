<?php

namespace Tests\Feature\Accounts;

use App\Filament\Dashboard;
use App\Filament\Widgets\EnrollmentByDepartmentChart;
use App\Filament\Widgets\EnrollmentTrendChart;
use App\Filament\Widgets\RecentEnrollmentsWidget;
use App\Filament\Widgets\RegistrarStatsWidget;
use App\Models\User;
use App\Modules\Accounting\Filament\Pages\InstallmentFees;
use App\Modules\Accounting\Filament\Pages\OtherSchoolFees;
use App\Modules\Accounts\Filament\Pages\LoginActivity;
use App\Modules\Accounts\Filament\Resources\Users\Pages\CreateUser;
use App\Modules\Accounts\Filament\Resources\Users\Pages\EditUser;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\HR\Filament\Pages\BiometricEnrollmentPage;
use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Filament\Pages\HrReports;
use App\Modules\HR\Filament\Pages\LeaveWorkflows;
use App\Modules\HR\Filament\Pages\Personnel;
use App\Modules\HR\Filament\Pages\ServiceRecordAndEducation;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentSummary;
use App\Modules\Registrar\Filament\Pages\Statistics\Enrollees;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PageAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->admin = tap(User::factory()->create())->assignRole('super_admin');
    }

    /** @param  array<int, string>  $roles  @param  array<int, string>  $pages */
    private function give(User $user, array $roles, array $pages, ?User $actor = null): User
    {
        app(AccountService::class)->update($actor ?? $this->admin, $user, ['username' => $user->username, 'name' => $user->name], $roles, null, $pages);

        return $user->fresh();
    }

    public function test_every_page_class_exists_and_module_permissions_alone_open_nothing(): void
    {
        foreach (PageAccess::pages() as $key => [, , $class]) {
            $this->assertTrue(class_exists($class), "{$key}: {$class}");
        }

        $panel = Filament::getPanel('admin');
        foreach ([...$panel->getResources(), ...$panel->getPages()] as $class) {
            // The Faculty pages open for the Teacher role (Administration's Faculty module), not for ticked pages.
            if (! in_array($class, [Dashboard::class, LoginActivity::class, Personnel::class, FacultyWorkspace::class], true)) {
                $this->assertNotEmpty(PageAccess::keysFor($class), $class);
            }
        }

        $user = User::factory()->create();
        $user->givePermissionTo('registrar.view');
        $this->actingAs($user);
        $this->assertFalse(EnrollmentResource::canAccess());
        $this->assertFalse(ClassPrograms::canAccess());
    }

    public function test_user_given_only_some_pages_opens_only_those(): void
    {
        $this->actingAs($this->admin);
        $dexter = User::factory()->create(['username' => 'dexter']);

        Livewire::test(EditUser::class, ['record' => $dexter->getRouteKey()])
            ->fillForm([
                'roles' => [],
                UserResource::pageField('Enrollment - Advising & Scheduling') => ['registrar.enrollments'],
                UserResource::pageField('Enrollment') => ['registrar.sections'],
                UserResource::pageField('Enrollment - Class Programs') => ['registrar.class_programs'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $dexter->refresh();
        $this->assertTrue($dexter->canAccessPanel(Filament::getPanel('admin')));
        $this->assertEqualsCanonicalizing(['registrar.enrollments', 'registrar.sections', 'registrar.class_programs'], app(AccountService::class)->pagesOf($dexter));
        $this->assertTrue(Audit::query()->where('auditable_id', $dexter->id)->where('event', 'sync')->exists());

        $this->actingAs($dexter);
        $this->get(EnrollmentResource::getUrl('index'))->assertOk();
        $this->get(EnrollmentResource::getUrl('create'))->assertOk();
        $this->get(SectionResource::getUrl('index'))->assertOk();
        $this->get(SectionResource::getUrl('create'))->assertOk();
        $this->get(ClassPrograms::getUrl())->assertOk();

        $this->get(CurriculumResource::getUrl('index'))->assertForbidden();
        $this->get(EncodeGrades::getUrl())->assertForbidden();
        $this->get(StudentResource::getUrl('index'))->assertForbidden();
        $this->get(EmployeeResource::getUrl('index'))->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();

        $this->get('/admin')->assertOk()
            ->assertSee('Enrollments')->assertSee('Class programs')
            ->assertDontSee('Curricula')->assertDontSee('Encode grades');

        // Taking a page away also takes away what it needed.
        $dexter = $this->give($dexter, [], ['registrar.enrollments']);
        $this->assertFalse($dexter->can('registrar.setup'));
        $this->assertTrue($dexter->can('registrar.enroll'));
        $this->actingAs($dexter);
        $this->get(ClassPrograms::getUrl())->assertForbidden();
    }

    public function test_roles_still_open_their_modules_and_pages_add_to_a_role(): void
    {
        $registrar = tap(User::factory()->create())->assignRole('registrar');
        $this->actingAs($registrar);
        $this->get(EncodeGrades::getUrl())->assertOk();
        $this->get(CurriculumResource::getUrl('index'))->assertOk();
        $this->get(AttendanceLogResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->give($registrar, ['registrar'], ['hr.attendance']));
        $this->get(AttendanceLogResource::getUrl('index'))->assertOk();
    }

    public function test_faculty_and_employees_in_the_administration_panel_get_only_self_service_pages(): void
    {
        $teacher = tap(User::factory()->create())->assignRole('teacher');
        $this->actingAs($teacher);
        $groups = collect(PageAccess::pages())->only(array_keys(app(AccountService::class)->pagesFromRoles($teacher)))->pluck(1)->unique()->sort()->values()->all();
        $this->assertSame(['Asset & Inventory - Warehousing', 'HR - Leave Application', 'Payroll'], $groups);

        foreach ([StudentResource::getUrl('index'), EnrollmentResource::getUrl('index'), SectionResource::getUrl('index'), ClassPrograms::getUrl(),
            EncodeGrades::getUrl(), EnrollmentSummary::getUrl(), Enrollees::getUrl(), CurriculumResource::getUrl('index')] as $url) {
            $this->get($url)->assertForbidden();
        }

        // The dashboard leaves out the student and enrollment figures; the shortcuts are only the pages kept.
        $this->get(Dashboard::getUrl())->assertOk()->assertDontSee('Curricula')
            ->assertDontSee('Enroll student')->assertDontSee('Class programs')->assertDontSee('Encode grades');
        $this->assertFalse(RegistrarStatsWidget::canView() || EnrollmentTrendChart::canView() || EnrollmentByDepartmentChart::canView() || RecentEnrollmentsWidget::canView());

        // The Employee role opens the same pages as a teacher there, without the faculty portal.
        $employee = tap(User::factory()->create())->assignRole('employee');
        $this->assertSame(array_keys(app(AccountService::class)->pagesFromRoles($teacher)), array_keys(app(AccountService::class)->pagesFromRoles($employee)));
        $this->assertTrue($employee->canAccessPanel(Filament::getPanel('admin')));
        $this->assertFalse($employee->canAccessFacultyPortal());
        $this->assertSame(['hr.file_own_leave', 'payroll.own_payslips'], $employee->getAllPermissions()->pluck('name')->filter(fn (string $n) => str_starts_with($n, 'hr.') || str_starts_with($n, 'payroll.'))->sort()->values()->all());

        // A page given to the user directly still opens.
        $this->actingAs($this->give($teacher, ['teacher'], ['registrar.encode_grades']));
        $this->get(EncodeGrades::getUrl())->assertOk();
    }

    public function test_cashiers_have_no_admission_enrollment_registrar_or_payroll_pages(): void
    {
        $cashier = tap(User::factory()->create())->assignRole('cashier');
        $modules = collect(app(AccountService::class)->pagesFromRoles($cashier))->keys()
            ->map(fn (string $key) => str(PageAccess::pages()[$key][1])->before(' - ')->value())->unique()->sort()->values()->all();
        $this->assertSame(['Asset & Inventory', 'Fees & Assessment', 'HR', 'Payroll'], $modules);
        $this->assertSame(['payroll.my_payslips'], collect(app(AccountService::class)->pagesFromRoles($cashier))->keys()->filter(fn (string $k) => str_starts_with($k, 'payroll.'))->values()->all());

        $this->actingAs($cashier);
        foreach ([StudentResource::getUrl('index'), EnrollmentResource::getUrl('index'), ClassPrograms::getUrl(), CurriculumResource::getUrl('index')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get(InstallmentFees::getUrl())->assertOk();
    }

    public function test_accountants_have_no_admission_enrollment_or_registrar_pages_and_every_role_has_self_service(): void
    {
        $accountant = tap(User::factory()->create())->assignRole('accountant');
        $modules = collect(app(AccountService::class)->pagesFromRoles($accountant))->keys()
            ->map(fn (string $key) => str(PageAccess::pages()[$key][1])->before(' - ')->value())->unique()->sort()->values()->all();
        $this->assertSame(['Accounting', 'Asset & Inventory', 'Fees & Assessment', 'HR', 'Payroll', 'Procurement'], $modules); // Procurement: Purchase Approvals
        $this->actingAs($accountant);
        $this->get(StudentResource::getUrl('index'))->assertForbidden();
        $this->get(EnrollmentResource::getUrl('index'))->assertForbidden();
        $this->get(CurriculumResource::getUrl('index'))->assertForbidden();

        $service = app(AccountService::class);
        foreach (Role::query()->where('name', '!=', 'super_admin')->pluck('name') as $role) {
            $this->assertEmpty(array_diff(RolesAndPermissionsSeeder::SELF_SERVICE_PAGES, array_keys($service->rolePages([$role]))), "{$role} lacks self-service pages");
        }
    }

    public function test_pages_are_listed_under_their_sidebar_module(): void
    {
        // As on the sidebar: Advise a student and the class-program pages are Enrollment; curricula and Registrar setup
        // are Registrar; fee maintenance is Fees & Assessment; Adjust Time-in / Time-out is Edtr.
        $groups = array_map(fn (array $page) => $page[1], PageAccess::pages());
        $this->assertSame('Enrollment - Advising & Scheduling', $groups['registrar.enrollments']);
        $this->assertSame('Enrollment - Change of Subjects', $groups['registrar.add_subjects']);
        $this->assertSame('Enrollment - Class Programs', $groups['registrar.class_programs']);
        $this->assertSame('Registrar - Curriculum', $groups['registrar.curricula']);
        $this->assertSame('Fees & Assessment - Fee maintenance', $groups['fees.fees']);
        $this->assertSame('Edtr - DTR Operations', $groups['hr.attendance']);
        $this->assertNotContains('Curriculum', $groups);
        $this->assertNotContains('Fee maintenance', $groups);

        // And in sidebar order: modules as the sidebar's groups, sub-menus and pages top to bottom.
        $grouped = PageAccess::grouped();
        $modules = array_values(array_unique(array_map(fn (string $group) => explode(' - ', $group)[0], array_keys($grouped))));
        $this->assertSame(['Admission', 'Enrollment', 'Fees & Assessment', 'Registrar', 'HR', 'Edtr'], array_slice($modules, 0, 6));
        $enrollment = array_values(array_filter(array_keys($grouped), fn (string $group) => str_starts_with($group, 'Enrollment')));
        $this->assertSame(['Enrollment', 'Enrollment - Rooms Monitoring', 'Enrollment - Class Programs', 'Enrollment - Faculty',
            'Enrollment - Advising & Scheduling', 'Enrollment - Change of Subjects', 'Enrollment - Statistics', 'Enrollment - Reports'], $enrollment);
        $this->assertSame(['payroll.my_payslips', 'payroll.runs', 'payroll.pay_items', 'payroll.overtime', 'payroll.setup'], array_keys($grouped['Payroll']));
        $this->assertEqualsCanonicalizing(array_keys(PageAccess::pages()), array_keys(array_merge(...array_values($grouped))), 'every page listed once');
    }

    public function test_personnel_screens_and_purchase_approvals_are_pages_of_their_own(): void
    {
        $this->assertSame(['201 File', 'Contact Info', 'Manage Team', 'Exit Interview / Separation', 'Upload Employee Picture', 'Salary/Benefits/Incentives Mgmt'],
            array_values(array_map(fn (string $key) => PageAccess::pages()[$key][0], PageAccess::keysFor(Personnel::class))));

        // Contact Info alone opens only that screen.
        $staff = $this->give(User::factory()->create(), [], ['hr.personnel.contact-info']);
        $this->actingAs($staff);
        $this->get(Personnel::getUrl(['screen' => 'contact-info']))->assertOk();
        $this->get(Personnel::getUrl(['screen' => '201-file']))->assertForbidden();

        // An HR officer has every screen; one left out is refused.
        $officer = tap(User::factory()->create())->assignRole('hr_officer');
        $this->actingAs($officer);
        $this->get(Personnel::getUrl(['screen' => 'salary-benefits']))->assertOk();
        $officer->forceFill(['excluded_pages' => ['hr.personnel.salary-benefits']])->save();
        $this->get(Personnel::getUrl(['screen' => 'salary-benefits']))->assertForbidden();
        $this->get(Personnel::getUrl(['screen' => 'manage-team']))->assertOk();
    }

    public function test_roles_tick_their_pages_on_the_account_form_and_a_page_can_be_left_out(): void
    {
        $this->actingAs($this->admin);
        $rolePages = fn (string $role) => array_keys(app(AccountService::class)->rolePages([$role]));
        [$registrarPages, $employeePages] = [$rolePages('registrar'), $rolePages('employee')];
        $same = fn (array $expected, array $actual) => $this->assertSame(collect($expected)->unique()->sort()->values()->all(), collect($actual)->unique()->sort()->values()->all());
        $ticked = fn ($page) => collect(PageAccess::grouped())->keys()->flatMap(fn (string $g) => $page->get('data.'.UserResource::pageField($g)) ?? [])->sort()->values()->all();

        // A new account starts with the Employee role and its pages ticked.
        $page = Livewire::test(CreateUser::class)->assertSet('data.roles', ['employee']);
        $same($employeePages, $ticked($page));

        // Ticking Registrar ticks its pages; unticking Employee unticks the pages only it opens.
        $page->set('data.roles', ['employee', 'registrar']);
        $same(array_unique([...$employeePages, ...$registrarPages]), $ticked($page));
        $page->set('data.roles', ['registrar']);
        $same(array_values(array_unique([...$registrarPages, ...array_intersect($employeePages, $registrarPages)])), $ticked($page));

        // Leave out Class programs for this registrar staff, and add a page the role doesn't open.
        $field = UserResource::pageField('Enrollment - Class Programs');
        $page->fillForm(['username' => 'rstaff', 'name' => 'Registrar Staff', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'])
            ->set("data.{$field}", array_values(array_diff($page->get("data.{$field}"), ['registrar.class_programs'])))
            ->set('data.'.UserResource::pageField('Edtr - DTR Operations'), ['hr.attendance'])
            ->call('create')->assertHasNoFormErrors();
        $staff = User::query()->where('username', 'rstaff')->sole();
        $this->assertSame(['registrar'], $staff->getRoleNames()->all());
        $this->assertSame(['registrar.class_programs'], $staff->excluded_pages);
        $this->assertSame(['hr.attendance'], app(AccountService::class)->pagesOf($staff));

        $this->actingAs($staff);
        $this->get(ClassPrograms::getUrl())->assertForbidden();
        $this->get(SectionResource::getUrl('index'))->assertOk();

        // The edit form shows the same ticks; ticking the page again gives it back.
        $this->actingAs($this->admin);
        $edit = Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()]);
        $this->assertNotContains('registrar.class_programs', $edit->get("data.{$field}"));
        $this->assertContains('hr.attendance', $edit->get('data.'.UserResource::pageField('Edtr - DTR Operations')));
        $edit->set("data.{$field}", [...$edit->get("data.{$field}"), 'registrar.class_programs'])->call('save')->assertHasNoFormErrors();
        $this->assertNull($staff->fresh()->excluded_pages);
        $this->actingAs($staff->fresh());
        $this->get(ClassPrograms::getUrl())->assertOk();
    }

    public function test_module_access_form_saves_new_pages_and_keeps_related_screens_independent(): void
    {
        $this->actingAs($this->admin);
        $staff = User::factory()->create(['username' => 'page-access-staff']);
        $this->get(UserResource::getUrl('edit', ['record' => $staff]))
            ->assertOk()->assertSee(['Module access', 'Assign RFID Card', 'Fingerprint Enrollment', 'Biometric Punch History',
                'Manual Leave Update', 'Teaching Load Assignment', 'Manpower Stats', 'Evaluation Questionnaires']);

        $selections = [
            UserResource::pageField('HR - Personnel') => ['hr.assign_rfid', 'hr.education'],
            UserResource::pageField('HR - Leave Application') => ['hr.apply_leave_credit', 'hr.manual_leave_update'],
            UserResource::pageField('HR - Reports and Statistics') => ['hr.reports.manpower-stats'],
            UserResource::pageField('Edtr - Working Hours Management') => ['hr.edtr.working-hours'],
            UserResource::pageField('Enrollment - Reports') => ['registrar.enrollment_summary'],
            UserResource::pageField('Fees & Assessment') => ['fees.installment_fees'],
            UserResource::pageField('System Administration') => ['accounts.personnel_profile'],
        ];
        Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['roles' => [], ...$selections])->call('save')->assertHasNoFormErrors();

        $this->actingAs($staff->fresh());
        $this->app->forgetInstance(NavigationManager::class);
        $this->get(BiometricEnrollmentPage::getUrl(['screen' => 'rfid']))->assertOk()->assertSee('Assign RFID Card');
        $this->get(BiometricEnrollmentPage::getUrl())->assertForbidden();
        $this->get(ServiceRecordAndEducation::getUrl(['screen' => 'education']))->assertOk();
        $this->get(ServiceRecordAndEducation::getUrl(['screen' => 'service-record']))->assertForbidden();
        $this->get(Edtr::getUrl(['screen' => 'working-hours']))->assertOk();
        $this->get(Edtr::getUrl(['screen' => 'regular-hours']))->assertForbidden();
        $this->get(HrReports::getUrl(['report' => 'manpower-stats']))->assertOk();
        $this->get(HrReports::getUrl(['report' => 'government-ids']))->assertForbidden();
        $this->get(route('documents.hr-report', ['report' => 'government-ids']))->assertForbidden();
        $this->get(LeaveWorkflows::getUrl(['screen' => 'apply-credit']))->assertOk();
        $this->get(LeaveWorkflows::getUrl(['screen' => 'start-interval']))->assertForbidden();
        $this->get(LeaveRequestResource::getUrl('manual-update'))->assertOk();
        $this->get(EnrollmentSummary::getUrl())->assertOk();
        $this->get(Enrollees::getUrl())->assertForbidden();
        $this->get(InstallmentFees::getUrl())->assertOk();
        $this->get(OtherSchoolFees::getUrl())->assertForbidden();
        $this->get(EmployeeResource::getUrl('profile'))->assertOk();
        $this->get(EmployeeResource::getUrl())->assertForbidden();
        $this->get('/admin')->assertOk()->assertSee('Assign RFID Card')->assertSee('Profile')->assertSee('Set Working Hours')
            ->assertDontSee('Fingerprint Enrollment')->assertDontSee('Set Regular Working Hours');
    }

    public function test_new_permissions_preserve_existing_page_assignments(): void
    {
        $staff = $this->give(User::factory()->create(['username' => 'legacy-page-access']), [], ['hr.employees', 'fees.payment']);
        $this->assertFalse($staff->can('page.hr.assign_rfid'));

        $migration = require database_path('migrations/accounts/2026_12_04_130000_register_module_page_permissions.php');
        $migration->up();

        $staff = $staff->fresh();
        $this->assertTrue($staff->can('page.hr.assign_rfid'));
        $this->assertTrue($staff->can('page.hr.fingerprint_enrollment'));
        $this->assertTrue($staff->can('page.fees.installment_fees'));
        $this->assertFalse($staff->can('page.hr.edtr.working-hours'));
    }

    public function test_only_a_super_admin_gives_the_user_accounts_page(): void
    {
        $manager = $this->give(User::factory()->create(), [], ['accounts.users']);
        $other = User::factory()->create();

        $this->assertArrayNotHasKey('accounts.users', app(AccountService::class)->assignablePages($manager));
        try {
            $this->give($other, [], ['accounts.users'], $manager);
            $this->fail('Expected a pages error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pages', $e->errors());
        }

        // Account managers can give other pages, but can't edit their own account.
        $other = $this->give($other, [], ['registrar.rooms'], $manager);
        $this->assertSame(['registrar.rooms'], app(AccountService::class)->pagesOf($other));
        $this->assertFalse($manager->can('update', $manager));
    }
}
