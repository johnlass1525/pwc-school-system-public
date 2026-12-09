<?php

namespace Tests\Feature\Students;

use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class StudentTemporaryPasswordTest extends RegistrarTestCase
{
    public function test_staff_issues_a_six_digit_password_that_expires_for_sign_in_and_open_setup_forms(): void
    {
        $this->freezeSecond();
        $student = Student::factory()->create();
        $student->forceFill(['portal_username' => 'current.login', 'portal_password' => 'personal-password'])->save();
        $this->actingAs($this->userWithRole('registrar'), 'web');

        Livewire::test(StudentPassword::class)->set('data.student_id', $student->id)
            ->callAction(TestAction::make('resetPassword')->schemaComponent('passwordActions', schema: 'content'))
            ->assertSee('Temporary password · New credentials required');

        $mailbox = app(NotificationMailbox::class);
        $mailbox->flush();
        $notification = collect($mailbox->pull())->firstWhere('title', 'Student password reset');
        $this->assertSame(1, preg_match('/Temporary password ([0-9]{6})\./', (string) ($notification['body'] ?? ''), $matches));
        $password = $matches[1];
        $student->refresh();
        $this->assertTrue(Hash::check($password, $student->getAuthPassword()));
        $this->assertTrue($student->portal_temporary_password_expires_at->equalTo(now()->addHour()));

        $login = route('student-portal.login');
        $authenticate = route('student-portal.authenticate');
        $setup = route('student-portal.setup');
        $credentials = ['username' => 'current.login', 'password' => $password];
        $this->post($authenticate, $credentials)->assertRedirect($setup);
        $this->get($setup)->assertSee('New username');

        $this->travel(1)->hours();
        $this->post(route('student-portal.complete-setup'), ['username' => 'new.login', 'password' => 'new-password'])->assertRedirect($setup);
        $this->get($setup)->assertDontSee('New username');
        $this->from($login)->post($authenticate, $credentials)->assertSessionHasErrors('username');
        $this->assertGuest('student');
        Livewire::test(StudentPassword::class)->set('data.student_id', $student->id)->assertSee('Temporary password expired');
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
        $this->assertNull($student->fresh()->portal_temporary_password_expires_at);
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
