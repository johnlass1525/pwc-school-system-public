<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Filament\Resources\Users\Pages\EditUser;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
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
        foreach (PageAccess::PAGES as $key => [, , $class]) {
            $this->assertTrue(class_exists($class), "{$key}: {$class}");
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
                UserResource::pageField('Registrar') => ['registrar.enrollments', 'registrar.sections', 'registrar.class_programs'],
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
        $teacher = tap(User::factory()->create())->assignRole('teacher');
        $this->actingAs($teacher);
        $this->get(EncodeGrades::getUrl())->assertOk();
        $this->get(CurriculumResource::getUrl('index'))->assertOk();
        $this->get(AttendanceLogResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->give($teacher, ['teacher'], ['hr.attendance']));
        $this->get(AttendanceLogResource::getUrl('index'))->assertOk();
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
