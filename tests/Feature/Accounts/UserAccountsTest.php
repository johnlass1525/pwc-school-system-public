<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Filament\Resources\Users\Pages\CreateUser;
use App\Modules\Accounts\Filament\Resources\Users\Pages\EditUser;
use App\Modules\Accounts\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\HR\Models\Employee;
use Database\Seeders\RolesAndPermissionsSeeder;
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
            ->fillForm([
                'username' => 'mreyes', 'name' => 'Maria Reyes', 'email' => '',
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
        // Role assignment is in the audit log; the password hash never is.
        $this->assertTrue(Audit::query()->where('auditable_id', $user->id)->where('event', 'sync')->exists());
        $this->assertFalse(Audit::query()->where('auditable_id', $user->id)->get()->contains(fn (Audit $a) => array_key_exists('password', $a->new_values ?? [])
            && $a->new_values['password'] !== 'changed'));

        auth()->logout();
        Livewire::test(\App\Filament\Auth\Login::class)
            ->fillForm(['username' => 'mreyes', 'password' => 'secret-pass-1'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_form_validates_username_password_and_roles(): void
    {
        $this->actingAs($this->admin);
        $this->account('teacher', ['username' => 'taken']);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'username' => 'taken', 'name' => 'X',
                'password' => 'short', 'password_confirmation' => 'different',
                'roles' => [],
            ])
            ->call('create')
            ->assertHasFormErrors(['username' => 'unique', 'password']);

        // Neither a role nor a page: the account could never sign in.
        Livewire::test(CreateUser::class)
            ->fillForm(['username' => 'nobody', 'name' => 'X', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'roles' => []])
            ->call('create')
            ->assertHasFormErrors(['roles']);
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
        $this->actingAs($this->admin);
        $this->get(UserResource::getUrl('index'))->assertOk()->assertSee('User accounts');

        $this->actingAs($this->account('registrar'));
        $this->get(UserResource::getUrl('index'))->assertForbidden();

        $manager = $this->account('hr_officer');
        $manager->givePermissionTo(['accounts.manage', 'page.accounts.users']);
        $this->actingAs($manager);
        $this->get(UserResource::getUrl('index'))->assertOk();
        $this->get(UserResource::getUrl('create'))->assertOk();
    }
}
