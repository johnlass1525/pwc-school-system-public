<?php

namespace Tests\Feature;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Models\User;
use App\Support\SchoolTheme;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UsernameLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
    }

    private function staff(array $attributes = []): User
    {
        return tap(User::factory()->create(['username' => 'jdelacruz', 'email' => 'juan@example.com', 'password' => 'secret-pass', ...$attributes]))
            ->assignRole('registrar');
    }

    public function test_login_page_asks_for_username(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Username')->assertDontSee('Email address');
    }

    public function test_login_page_is_school_branded(): void
    {
        $this->assertFileExists(public_path('images/school-logo.png'));

        $this->get('/admin/login')->assertOk()
            ->assertSee('images/school-logo.png', false)
            ->assertSee(config('school.name'))
            ->assertSee('Welcome back')
            ->assertSee('--school-primary-600: '.app(SchoolTheme::class)->primary()[600], false)
            ->assertSee('name="viewport"', false);             // phones scale correctly
    }

    public function test_staff_sign_in_with_username_and_password(): void
    {
        $user = $this->staff();

        Livewire::test(Login::class)
            ->fillForm(['username' => 'jdelacruz', 'password' => 'secret-pass'])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_or_email_instead_of_username_is_rejected(): void
    {
        $this->staff();

        Livewire::test(Login::class)
            ->fillForm(['username' => 'jdelacruz', 'password' => 'wrong'])
            ->call('authenticate')
            ->assertHasFormErrors(['username']);

        Livewire::test(Login::class)
            ->fillForm(['username' => 'juan@example.com', 'password' => 'secret-pass'])
            ->call('authenticate')
            ->assertHasFormErrors(['username']);

        $this->assertGuest();
    }

    public function test_user_can_change_username_and_password_on_profile(): void
    {
        $user = $this->staff();
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm([
                'username' => 'juan.dc',
                'name' => 'Juan Dela Cruz',
                'email' => '',
                'password' => 'new-password-1',
                'passwordConfirmation' => 'new-password-1',
                'currentPassword' => 'secret-pass',
            ])
            ->call('save')
            ->assertHasFormErrors(['username' => 'alpha_dash']); // dots not allowed

        Livewire::test(EditProfile::class)
            ->fillForm([
                'username' => 'juan_dc',
                'name' => 'Juan Dela Cruz',
                'email' => '',
                'password' => 'new-password-1',
                'passwordConfirmation' => 'new-password-1',
                'currentPassword' => 'secret-pass',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertSame('juan_dc', $user->username);
        $this->assertNull($user->email);
        $this->assertTrue(Hash::check('new-password-1', $user->password));
    }

    public function test_username_must_be_unique_on_profile(): void
    {
        $this->staff(['username' => 'taken', 'email' => 'other@example.com']);
        $me = $this->staff(['username' => 'me', 'email' => 'me@example.com']);
        $this->actingAs($me);

        Livewire::test(EditProfile::class)
            ->fillForm(['username' => 'taken'])
            ->call('save')
            ->assertHasFormErrors(['username' => 'unique']);
    }

    public function test_create_user_command(): void
    {
        $this->artisan('pwc:create-user', [
            '--username' => 'maria',
            '--name' => 'Maria Santos',
            '--email' => '',
            '--role' => 'teacher',
            '--password' => 'teacher-pass',
        ])->assertSuccessful();

        $user = User::query()->where('username', 'maria')->sole();
        $this->assertTrue($user->hasRole('teacher'));
        $this->assertNull($user->email);

        $this->artisan('pwc:create-user', [
            '--username' => 'maria', '--name' => 'Dup', '--email' => '', '--role' => 'teacher', '--password' => 'teacher-pass',
        ])->assertFailed();
    }
}
