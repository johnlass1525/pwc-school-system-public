<?php

namespace Tests\Feature\Students;

use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class StudentTemporaryPasswordTest extends RegistrarTestCase
{
    public function test_staff_can_see_the_same_six_digit_password_after_reloading_and_it_remains_valid_until_used(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_username' => 'current.login', 'portal_password' => 'personal-password'])->save();
        $registrar = $this->userWithRole('registrar');
        $this->actingAs($registrar, 'web');

        $page = Livewire::test(StudentPassword::class)->set('data.student_id', $student->id)
            ->assertSet('studentId', $student->id)
            ->callAction(TestAction::make('resetPassword')->schemaComponent('passwordActions', schema: 'content'))
            ->assertNotified('Student password reset')
            ->assertSee('Temporary password · New credentials required');

        $student->refresh();
        $password = $student->portal_temporary_password;
        $this->assertMatchesRegularExpression('/\A[0-9]{6}\z/', $password);
        $this->assertTrue(Hash::check($password, $student->getAuthPassword()));
        $this->assertNotSame($password, $student->getRawOriginal('portal_temporary_password'));
        $this->assertArrayNotHasKey('portal_temporary_password', $student->toArray());
        $page->assertSee("Temporary password {$password}");

        $url = StudentPassword::getUrl(['student' => $student->id], panel: 'admin');
        $this->get($url)->assertOk()->assertSee([$student->full_name, "Temporary password {$password}"]);
        $this->actingAs($this->userWithRole('teacher'), 'web')->get($url)->assertForbidden()->assertDontSee("Temporary password {$password}");

        $this->travel(2)->days();
        $this->actingAs($registrar, 'web')->get($url)->assertOk()->assertSee("Temporary password {$password}");
        $setup = route('student-portal.setup');
        $this->get(route('student-portal.login'))->assertDontSee("Temporary password {$password}");
        $this->post(route('student-portal.authenticate'), ['username' => 'current.login', 'password' => $password])->assertRedirect($setup);
        $this->get($setup)->assertSee('New username');

        $this->post(route('student-portal.complete-setup'), ['username' => 'new.login', 'password' => 'new-password'])
            ->assertRedirect(route('student-portal.home'));
        $this->assertNull($student->fresh()->getRawOriginal('portal_temporary_password'));
        $this->get($url)->assertOk()->assertSee('Personal password set')->assertDontSee("Temporary password {$password}");
    }

    public function test_six_digit_password_locks_after_five_failed_attempts_on_the_account(): void
    {
        $student = Student::factory()->create();
        $accounts = app(StudentPortalAccounts::class);
        $password = $accounts->resetPassword($student);
        $incorrectPassword = $password === '123456' ? '654321' : '123456';
        $login = route('student-portal.login');
        $authenticate = route('student-portal.authenticate');
        $credentials = ['username' => $student->student_no, 'password' => $password];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$attempt}"])->from($login)
                ->post($authenticate, [...$credentials, 'password' => $incorrectPassword])->assertSessionHasErrors('username');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.6'])->post($authenticate, $credentials)->assertSessionHasErrors('username');
        $this->assertSame(5, $student->fresh()->portal_failed_attempts);
        $this->assertGuest('student');

        $accounts->resetRetries($student->refresh());
        $this->post($authenticate, $credentials)->assertRedirect(route('student-portal.setup'));
        $this->post(route('student-portal.complete-setup'), ['username' => 'chosen.login', 'password' => 'chosen-password'])
            ->assertRedirect(route('student-portal.home'));
        $this->assertNull($student->fresh()->portal_temporary_password);
    }

    public function test_previously_issued_temporary_password_still_allows_setup(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'legacy-temporary-password', 'portal_requires_setup' => true])->save();

        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => 'legacy-temporary-password'])
            ->assertRedirect(route('student-portal.setup'));
        $this->get(route('student-portal.setup'))->assertSee('New username');
    }
}
