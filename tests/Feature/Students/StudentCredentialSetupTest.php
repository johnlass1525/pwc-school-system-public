<?php

namespace Tests\Feature\Students;

use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use Filament\Notifications\NotificationMailbox;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class StudentCredentialSetupTest extends RegistrarTestCase
{
    public function test_staff_can_pause_and_resume_setup_for_a_default_account(): void
    {
        $token = StudentPortalAccounts::newSetupToken();
        $student = Student::factory()->create();
        $student->forceFill(['portal_requires_setup' => true, 'portal_setup_code_hash' => hash('sha256', $token)])->save();
        $personalAccount = Student::factory()->create();
        $personalAccount->forceFill(['portal_password' => 'personal-password'])->save();
        $setup = route('student-portal.setup');
        $complete = route('student-portal.complete-setup');
        $credentials = ['username' => 'student.chosen', 'password' => 'a-new-password'];

        $this->actingAs($this->userWithRole('registrar'), 'web');
        $page = Livewire::test(StudentPassword::class)
            ->set('data.student_id', $personalAccount->id)
            ->assertDontSee('Allow username and password setup')
            ->set('data.student_id', $student->id)
            ->assertSee('Allow username and password setup')
            ->assertSet('allowCredentialSetup', true);

        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => $student->student_no])->assertRedirect($setup);
        $this->get(StudentPortalAccounts::setupLink($student, $token))->assertRedirect($setup);
        $this->get($setup)->assertSee('New username');

        $page->set('allowCredentialSetup', false)->assertNotified('Credential setup paused');
        $this->assertTrue($student->fresh()->portal_setup_paused);
        $this->get($setup)->assertOk()->assertSee('paused username and password setup')->assertDontSee('New username');
        $this->post($complete, $credentials)->assertRedirect($setup);
        $this->assertGuest('student');

        $page->set('data.student_id', $personalAccount->id)
            ->set('data.student_id', $student->id)
            ->assertSet('allowCredentialSetup', false)
            ->set('allowCredentialSetup', true)->assertNotified('Credential setup allowed');
        $this->assertFalse($student->fresh()->portal_setup_paused);
        $this->get($setup)->assertOk()->assertSee(['New username', 'New password']);
        $this->post($complete, $credentials)->assertRedirect(route('student-portal.home'));
        $this->assertSame($credentials['username'], $student->fresh()->portalLoginId());
        $page->set('data.student_id', $student->id)->assertDontSee('Allow username and password setup');
    }

    public function test_enabling_an_older_default_account_issues_a_private_link_for_setup(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => $student->student_no])->save();
        $setup = route('student-portal.setup');
        $this->actingAs($this->userWithRole('registrar'), 'web');

        Livewire::test(StudentPassword::class)
            ->set('data.student_id', $student->id)
            ->assertSee('Allow username and password setup')
            ->assertSet('allowCredentialSetup', false)
            ->set('allowCredentialSetup', true)
            ->assertSet('allowCredentialSetup', true);

        $mailbox = app(NotificationMailbox::class);
        $mailbox->flush();
        $notification = collect($mailbox->pull())->firstWhere('title', 'Credential setup allowed');
        $link = collect($notification['actions'] ?? [])->firstWhere('label', 'Student Portal setup link')['url'] ?? null;
        $this->assertIsString($link);

        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => $student->student_no])->assertRedirect($setup);
        $this->get($setup)->assertOk()->assertSee('private setup link')->assertDontSee('New username');
        $credentials = ['username' => 'new.student', 'password' => 'new-student-password'];
        $this->post(route('student-portal.complete-setup'), $credentials)->assertRedirect($setup);
        $this->assertGuest('student');
        $this->get($link)->assertRedirect($setup);
        $this->post(route('student-portal.complete-setup'), $credentials)->assertRedirect(route('student-portal.home'));
        $this->assertAuthenticatedAs($student, 'student');
    }
}
