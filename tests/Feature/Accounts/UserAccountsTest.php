<?php

namespace Tests\Feature\Accounts;

use App\Filament\Auth\Login;
use App\Models\User;
use App\Modules\Accounts\Filament\Pages\LoginActivity;
use App\Modules\Accounts\Filament\Pages\ParentAccounts;
use App\Modules\Accounts\Filament\Pages\SystemColorScheme;
use App\Modules\Accounts\Filament\Resources\Users\Pages\CreateUser;
use App\Modules\Accounts\Filament\Resources\Users\Pages\EditUser;
use App\Modules\Accounts\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\HR\Filament\Pages\BiometricEnrollmentPage;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Pages\OverrideStudentLoad;
use App\Modules\Registrar\Filament\Resources\Rooms\RoomResource;
use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use Database\Seeders\RolesAndPermissionsSeeder;
use DOMDocument;
use DOMXPath;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class UserAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->admin = tap(User::factory()->create(['username' => 'admin']))->assignRole('super_admin');
    }

    private function account(string $role, array $attributes = []): User
    {
        return tap(User::factory()->create($attributes))->assignRole($role);
    }

    private function rejects(callable $call, string $field, string $contains): void
    {
        try {
            $call();
            $this->fail("Expected a {$field} error");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
            $this->assertStringContainsString($contains, $e->errors()[$field][0]);
        }
    }

    public function test_admin_creates_an_account_that_can_sign_in_with_its_username(): void
    {
        $employee = Employee::factory()->create();
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->assertFormFieldDoesNotExist('name')
            ->fillForm([
                'username' => 'mreyes', 'email' => '',
                'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
                'roles' => ['registrar', 'teacher'], 'employee_id' => $employee->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Account mreyes created');

        $user = User::query()->where('username', 'mreyes')->sole();
        $this->assertEqualsCanonicalizing(['registrar', 'teacher'], $user->getRoleNames()->all());
        $this->assertNull($user->email);
        $this->assertTrue(Hash::check('secret-pass-1', $user->password));
        $this->assertSame($user->id, $employee->fresh()->user_id);
        $this->assertSame($employee->full_name, $user->name);
        // Role assignment is in the audit log; the password hash never is.
        $this->assertTrue(Audit::query()->where('auditable_id', $user->id)->where('event', 'sync')->exists());
        $this->assertFalse(Audit::query()->where('auditable_id', $user->id)->get()->contains(fn (Audit $a) => array_key_exists('password', $a->new_values ?? [])
            && $a->new_values['password'] !== 'changed'));

        auth()->logout();
        Livewire::test(Login::class)
            ->fillForm(['username' => 'mreyes', 'password' => 'secret-pass-1'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audits', ['user_id' => $user->id, 'event' => 'signed_in']);
    }

    public function test_user_table_uses_the_current_employee_name_and_keeps_unlinked_accounts_visible(): void
    {
        $linked = $this->account('teacher', ['name' => 'Old account name']);
        $employee = Employee::factory()->create([
            'user_id' => $linked->id,
            'first_name' => 'Mariana',
            'last_name' => 'Valencia',
        ]);
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'username' => 'standalone', 'password' => 'secret-pass-1',
                'password_confirmation' => 'secret-pass-1', 'roles' => ['teacher'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $unlinked = User::query()->where('username', 'standalone')->sole();
        $this->assertSame('standalone', $unlinked->name);

        $list = Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('name', $employee->full_name, $linked)
            ->assertTableColumnStateSet('name', 'standalone', $unlinked)
            ->sortTable('name')
            ->assertCanSeeTableRecords([$unlinked, $linked], inOrder: true)
            ->searchTable('Mariana Valencia')
            ->assertCanSeeTableRecords([$linked])
            ->assertCanNotSeeTableRecords([$unlinked]);

        $employee->update(['last_name' => 'Navarro']);
        $list->searchTable('Navarro')->assertCanSeeTableRecords([$linked])
            ->assertTableColumnStateSet('name', $employee->full_name, $linked);
    }

    public function test_form_validates_username_password_and_roles(): void
    {
        $this->actingAs($this->admin);
        $this->account('teacher', ['username' => 'taken']);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'username' => 'taken',
                'password' => 'short', 'password_confirmation' => 'different',
                'roles' => [],
            ])
            ->call('create')
            ->assertHasFormErrors(['username' => 'unique', 'password']);

        // Neither a role nor a page: the account could never sign in.
        Livewire::test(CreateUser::class)
            ->fillForm(['username' => 'nobody', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'roles' => []])
            ->call('create')
            ->assertHasFormErrors(['roles']);
    }

    public function test_edit_relinks_the_employee_and_updates_the_displayed_name(): void
    {
        $user = $this->account('teacher', ['username' => 'linked-staff', 'name' => 'Account name']);
        $previousEmployee = Employee::factory()->create(['user_id' => $user->id, 'last_name' => 'Reyes']);
        $newEmployee = Employee::factory()->create(['last_name' => 'Santos']);
        $this->actingAs($this->admin);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->assertFormFieldDoesNotExist('name')
            ->assertSchemaStateSet(['employee_id' => $previousEmployee->id])
            ->fillForm(['employee_id' => $newEmployee->id])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(UserResource::getUrl('index'));

        $this->assertNull($previousEmployee->fresh()->user_id);
        $this->assertTrue($user->fresh()->employee->is($newEmployee));
        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('name', $newEmployee->full_name, $user);
    }

    public function test_edit_changes_roles_and_deactivated_accounts_cannot_sign_in(): void
    {
        $teacher = $this->account('teacher', ['username' => 'jdc']);
        $this->actingAs($this->admin);

        Livewire::test(EditUser::class, ['record' => $teacher->getRouteKey()])
            ->assertSchemaStateSet(['roles' => ['teacher']])
            ->fillForm(['roles' => ['cashier'], 'is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $teacher->refresh();
        $this->assertSame(['cashier'], $teacher->getRoleNames()->all());
        $this->assertFalse($teacher->is_active);
        $this->assertFalse($teacher->canAccessPanel(Filament::getPanel('admin')));

        app(AccountService::class)->setActive($this->admin, $teacher, true);
        $this->assertTrue($teacher->fresh()->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_reset_password_is_logged_without_the_password(): void
    {
        $teacher = $this->account('teacher');
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)
            ->callTableAction('resetPassword', $teacher, ['password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123'])
            ->assertHasNoTableActionErrors()
            ->assertNotified("Password reset for {$teacher->username}");

        $this->assertTrue(Hash::check('new-pass-123', $teacher->fresh()->password));
        $audit = Audit::query()->where('auditable_id', $teacher->id)->where('event', 'password_reset')->sole();
        $this->assertSame(['password' => 'changed'], $audit->new_values);
        $this->assertSame($this->admin->id, (int) $audit->user_id);
    }

    public function test_super_admin_safeguards(): void
    {
        $service = app(AccountService::class);
        $manager = $this->account('teacher');
        $manager->givePermissionTo('accounts.manage');

        // Can't lock yourself out or remove the last super admin.
        $this->rejects(fn () => $service->setActive($this->admin, $this->admin, false), 'user', 'your own account');
        $this->rejects(fn () => $service->update($this->admin, $this->admin, ['username' => 'admin', 'name' => 'A'], ['registrar']), 'roles', 'your own Super Admin');
        $second = $this->account('super_admin');
        // (With $second active, the first could be deactivated by the second.)
        $service->setActive($second, $this->admin, false);
        $this->rejects(fn () => $service->setActive($this->admin->fresh(), $second, false), 'user', 'only active super admin');

        // An account manager who isn't a super admin can't hand out Super Admin.
        $this->assertArrayNotHasKey('super_admin', $service->assignableRoles($manager));
        $this->rejects(fn () => $service->create($manager, ['username' => 'boss', 'name' => 'B', 'password' => 'secret-pass-1'], ['super_admin']), 'roles', 'Only a super admin');
        $this->assertFalse($manager->can('update', $second));
        $this->assertTrue($manager->can('update', $this->account('teacher')));
    }

    public function test_access_is_limited_to_account_managers(): void
    {
        $this->actingAs($this->account('registrar'));
        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get('/admin')->assertOk()->assertDontSeeHtml('data-group-label="System Administration"');
    }

    public function test_delegated_account_managers_can_open_system_administration(): void
    {
        $manager = $this->account('hr_officer');
        $manager->givePermissionTo(['accounts.manage', 'page.accounts.users']);
        $this->actingAs($manager);
        $this->get(UserResource::getUrl('index'))->assertOk()
            ->assertSeeHtml('data-group-label="System Administration"');
        $this->get(UserResource::getUrl('create'))->assertOk();
        $this->get(RoomResource::getUrl())->assertForbidden();
    }

    public function test_system_administration_groups_reference_links_and_keeps_user_accounts_open(): void
    {
        $this->actingAs($this->admin);
        $response = $this->get(UserResource::getUrl())->assertOk()
            ->assertDontSeeHtml('data-group-label="Settings"');
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $sidebar = new DOMXPath($document);
        $group = '//li[@data-group-label="System Administration"]/ul';

        $sections = collect(iterator_to_array($sidebar->query($group.'/li[@data-sidebar-section]')))
            ->map->getAttribute('data-sidebar-section')->all();
        $this->assertSame(['user-management', 'set-parameters', 'override-parameters', 'application-fix', 'system-tracking'], $sections);

        $labels = [
            'user-management' => [
                'User Accounts', 'Profile', 'Login Activity', 'Assign RFID to Login ID',
                'Fingerprint Enrollment', 'Fingerprint Bypass', 'Student Password', 'Parent Accounts',
            ],
            'set-parameters' => [
                'Set System Dates', 'Set System Color Scheme', 'Set Birthday Message', 'Lock Curriculum', 'Lock Fees',
                'Grade Sheet Setting', 'eSecurity', 'User Account Validity', 'System Setting', 'Manage Module/Submodule Links',
                'Message System', 'Set Enrollment-advising Rules', 'Other System Setting',
            ],
            'override-parameters' => [
                'Room Capacity', 'Allow Pre-requisite Subject', 'Min. Subject Capacity', 'Student Load',
                'Student Overload Detail', 'Student Repeater',
            ],
            'application-fix' => [
                'Room Info Not Found', 'Check Class Program Error', 'Check Room Assignment Error',
            ],
            'system-tracking' => ['Final Grade Modification', 'Account Access Changes'],
        ];

        foreach ($labels as $section => $expected) {
            $items = $sidebar->query($group.'/li[@data-sidebar-section="'.$section.'"]/details/ul/li/*');
            $this->assertSame($expected, collect(iterator_to_array($items))->map(fn ($item) => trim($item->textContent))->all());
        }

        $parameters = $sidebar->query($group.'/li[@data-sidebar-section="set-parameters"]/details/ul')->item(0);
        $this->assertSame(13, $sidebar->query('./li/a', $parameters)->length);
        $overrides = $sidebar->query($group.'/li[@data-sidebar-section="override-parameters"]/details/ul')->item(0);
        $this->assertSame(6, $sidebar->query('./li/a', $overrides)->length);

        $userManagement = $sidebar->query($group.'/li[@data-sidebar-section="user-management"]/details[@open]')->item(0);
        $this->assertNotNull($userManagement);
        $this->assertSame(UserResource::getUrl(), $sidebar->query('.//a[@aria-current="page"]', $userManagement)->item(0)?->getAttribute('href'));

        foreach ([
            EmployeeResource::getUrl('profile'), LoginActivity::getUrl(), SchoolYearResource::getUrl(),
            RoomResource::getUrl(), AddSubjects::getUrl(), OverrideStudentLoad::getUrl(),
            BiometricEnrollmentPage::getUrl(['screen' => 'rfid']), BiometricEnrollmentPage::getUrl(), SystemColorScheme::getUrl(),
            BiometricEnrollmentPage::getUrl(['screen' => 'bypass']), ParentAccounts::getUrl(),
        ] as $url) {
            $this->assertCount(1, $sidebar->query($group.'//a[@href="'.$url.'"]'));
        }
    }

    public function test_user_management_opens_the_granted_biometric_screen(): void
    {
        $staff = User::factory()->create();
        $staff->givePermissionTo('hr.manage', 'page.hr.assign_rfid');
        $this->actingAs($staff);

        $url = BiometricEnrollmentPage::getUrl(['screen' => 'rfid']);
        $response = $this->get($url)->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $sidebar = new DOMXPath($document);
        $menu = '//li[@data-group-label="System Administration"]//li[@data-sidebar-section="user-management"]/details[@open]';
        $link = $sidebar->query($menu.'//a[@aria-current="page"]')->item(0);

        $this->assertSame($url, $link?->getAttribute('href'));
        $this->assertSame('Assign RFID to Login ID', trim($link->textContent));
        $response->assertDontSee(['Fingerprint Enrollment', 'Fingerprint Bypass']);
        $this->get(BiometricEnrollmentPage::getUrl())->assertForbidden();
        $this->get(BiometricEnrollmentPage::getUrl(['screen' => 'bypass']))->assertForbidden();
    }
}
