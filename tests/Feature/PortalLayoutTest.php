<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Support\SchoolTheme;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Facade;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class PortalLayoutTest extends RegistrarTestCase
{
    public function test_one_sign_in_page_for_everyone_without_portal_choices(): void
    {
        $login = route('filament.admin.auth.login');
        $response = $this->get($login)->assertOk()->assertSee('Students, parents, faculty and staff')
            ->assertDontSee('Choose where to sign in')->assertDontSee('Student evaluation sign-in');
        $this->assertCount(0, HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelectorAll('.pwc-login-options a'));

        // The old Student/Parent and Faculty sign-in pages forward to it.
        foreach ([route('student-portal.login'), route('student-portal.login', ['account' => 'parent']), route('parent-portal.login'), route('filament.faculty.auth.login')] as $old) {
            $this->startNewRequestScope();
            $this->followingRedirects()->get($old)->assertOk()->assertSee('Students, parents, faculty and staff');
        }
    }

    public function test_staff_faculty_students_and_parents_sign_in_on_the_same_form(): void
    {
        $login = fn (string $username, string $password) => Livewire::test(Login::class)
            ->fillForm(['username' => $username, 'password' => $password])->call('authenticate');

        Filament::setCurrentPanel('admin');
        $this->userWithRole('registrar')->forceFill(['username' => 'reg.staff', 'password' => 'staff-pass-1'])->save();
        $login('reg.staff', 'staff-pass-1')->assertHasNoFormErrors()->assertRedirect(Filament::getPanel('admin')->getUrl());
        $this->assertAuthenticated('web');
        auth()->guard('web')->logout();

        // Faculty with no other role land on the Faculty Portal.
        $this->userWithRole('teacher')->forceFill(['username' => 'teach.one', 'password' => 'teach-pass-1'])->save();
        $login('teach.one', 'teach-pass-1')->assertRedirect(Filament::getPanel('faculty')->getUrl());
        auth()->guard('web')->logout();

        // A student: the Student Portal. A wrong password, or no account, is refused on the form.
        $student = Student::factory()->create();
        $student->forceFill(['portal_username' => 'ana.student', 'portal_password' => 'student-pass-1'])->save();
        $login('ana.student', 'wrong-pass')->assertHasErrors('data.username');
        $login('nobody.here', 'wrong-pass')->assertHasErrors('data.username');
        $login('Ana.Student', 'student-pass-1')->assertRedirect(route('student-portal.home'));
        $this->assertAuthenticatedAs($student, 'student');
        auth()->guard('student')->logout();

        // A parent: the Parent Portal.
        $guardian = Guardian::query()->create(['last_name' => 'Cruz', 'first_name' => 'Rosa']);
        $student->guardians()->attach($guardian->id, ['relationship' => 'mother', 'is_primary' => true]);
        $guardian->forceFill(['portal_username' => 'rosa.parent', 'portal_password' => 'parent-pass-1', 'portal_enabled' => true])->save();
        $login('rosa.parent', 'parent-pass-1')->assertRedirect(route('parent-portal.home'));
        $this->assertAuthenticatedAs($guardian, 'parent');
        auth()->guard('parent')->logout();

        // A student and a parent with the same username: the account the password is for.
        $guardian->forceFill(['portal_username' => 'ana.student', 'portal_password' => 'parent-pass-2'])->save();
        $login('ana.student', 'parent-pass-2')->assertRedirect(route('parent-portal.home'));
        $this->assertAuthenticatedAs($guardian, 'parent');
    }

    public function test_students_open_faculty_evaluation_from_their_portal(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'student-password'])->save();
        $this->post(route('student-portal.authenticate'), ['username' => $student->portalLoginId(), 'password' => 'student-password'])
            ->assertRedirect(route('student-portal.home'));

        $this->get(route('student-portal.home'))->assertOk()->assertSee('Faculty Evaluation')
            ->assertSee('href="'.route('student-evaluation.index').'"', escape: false);
        $this->get(route('student-evaluation.index'))->assertOk()->assertSee('Back to Student Portal')->assertDontSee('Sign out');
    }

    public function test_student_and_faculty_use_the_school_shell_with_their_own_pages(): void
    {
        app(SchoolTheme::class)->save(['system_name' => 'School Workspace', 'primary_color' => '#196859', 'accent_color' => '#dda94a', 'logo_path' => null]);
        $teacher = $this->userWithRole('teacher');
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'student-password'])->save();
        $faculty = FacultyWorkspace::getUrl(panel: 'faculty');
        $home = route('student-portal.home');

        $this->actingAs($teacher, 'faculty')->get($faculty)->assertOk()
            ->assertSee(['School Workspace', 'Class Management', 'Grade Sheets'])
            ->assertSee('id="fi-main-sidebar"', escape: false)->assertSee('--sidebar-width: 15rem;', escape: false)
            ->assertDontSee('Student Account')->assertDontSee('System Administration');
        $this->get($home)->assertRedirect(route('student-portal.login'));

        $this->startNewRequestScope();
        $this->actingAs($student, 'student')->get($home)->assertOk()
            ->assertSee(['School Workspace', 'Student Account', 'Academic Performance', 'Grading Per Exam Period'])
            ->assertSee('id="fi-main-sidebar"', escape: false)->assertSee('--sidebar-width: 15rem;', escape: false)
            ->assertSee(route('student-portal.logout'))->assertDontSee('Class Management')->assertDontSee('System Administration')
            ->assertDontSee('ui-avatars.com');
        $this->post(route('student-portal.logout'))->assertRedirect(route('student-portal.login'));
        $this->assertGuest('student');
        $this->assertAuthenticatedAs($teacher, 'faculty');
    }

    private function startNewRequestScope(): void
    {
        $this->app->forgetScopedInstances();
        Facade::clearResolvedInstances();
    }
}
