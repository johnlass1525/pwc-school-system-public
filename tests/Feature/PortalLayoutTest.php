<?php

namespace Tests\Feature;

use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\Students\Models\Student;
use App\Support\SchoolTheme;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Facade;
use Tests\Feature\Registrar\RegistrarTestCase;

class PortalLayoutTest extends RegistrarTestCase
{
    public function test_each_sign_in_form_has_the_same_three_portal_choices(): void
    {
        $options = [
            'Student/Parent' => route('student-portal.login'),
            'Faculty' => route('filament.faculty.auth.login'),
            'Administration' => route('filament.admin.auth.login'),
        ];

        foreach ($options as $active => $url) {
            $this->startNewRequestScope();
            $response = $this->get($url)->assertOk()->assertSee('aria-label="Choose where to sign in"', escape: false);
            foreach ($options as $label => $destination) {
                $response->assertSee('href="'.$destination.'"', escape: false)->assertSee($label);
            }
            $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
            $this->assertCount(3, $document->querySelectorAll('.pwc-login-options a'), $url);
            $selected = $document->querySelector('.pwc-login-options a[aria-current="page"]');
            $this->assertSame($active, trim($selected?->textContent ?? ''), $url);
        }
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
