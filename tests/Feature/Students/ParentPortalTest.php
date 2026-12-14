<?php

namespace Tests\Feature\Students;

use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounts\Filament\Pages\ParentAccounts;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Enums\StudentPortalPage;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\ParentPortalAccounts;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class ParentPortalTest extends RegistrarTestCase
{
    public function test_delegated_staff_can_issue_a_single_use_link_for_a_parent_to_set_credentials(): void
    {
        $student = Student::factory()->create();
        $guardian = $this->linkGuardian($student);
        $home = route('parent-portal.home');
        $login = route('parent-portal.login');
        $setup = route('parent-portal.setup');
        $this->get($home)->assertRedirect($login);
        $this->get($login)->assertOk()->assertSee(['Parent sign in', route('student-portal.login')]);
        $this->get(route('student-portal.login'))->assertOk()->assertSee($login);
        $this->get($setup)->assertRedirect($login);

        $this->actingAs($staff = $this->userWithRole('teacher'), 'web');
        $page = ParentAccounts::getUrl(panel: 'admin');
        $this->get($page)->assertForbidden();
        $staff->givePermissionTo('page.accounts.parent_accounts');
        $this->get($page)->assertOk()->assertSee('Parent Accounts');

        Livewire::test(ParentAccounts::class)->searchTable($student->student_no)
            ->assertCanSeeTableRecords([$guardian])
            ->callTableAction('issueSetupLink', $guardian, data: ['username' => 'Family.Account'])
            ->assertHasNoTableActionErrors();

        $mailbox = app(NotificationMailbox::class);
        $mailbox->flush();
        $notification = collect($mailbox->pull())->firstWhere('title', 'Parent Portal setup link created');
        $link = collect($notification['actions'] ?? [])->firstWhere('label', 'Parent Portal setup link')['url'] ?? null;
        $this->assertIsString($link);
        $this->assertNull($guardian->fresh()->getAuthPassword());
        Auth::guard('web')->logout();

        $credentials = ['username' => 'family.account', 'password' => 'new-parent-password', 'password_confirmation' => 'new-parent-password'];
        $this->post(route('parent-portal.authenticate'), ['username' => $student->student_no, 'password' => $student->student_no])
            ->assertSessionHasErrors('username');
        $this->post(route('parent-portal.complete-setup'), $credentials)->assertRedirect($login);
        $this->get($link)->assertRedirect($setup)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($setup)->assertOk()->assertSee('family.account');
        $this->post(route('parent-portal.complete-setup'), $credentials)->assertRedirect($home);

        $this->assertAuthenticatedAs($guardian, 'parent');
        $this->assertGuest('web');
        $this->assertGuest('student');
        $this->assertTrue(Hash::check($credentials['password'], $guardian->fresh()->getAuthPassword()));
        $this->assertNull($guardian->fresh()->portal_setup_token_hash);
        $this->get($link)->assertNotFound();
        $this->post(route('parent-portal.logout'))->assertRedirect($login);
        $this->post(route('parent-portal.authenticate'), [...$credentials, 'username' => 'FAMILY.ACCOUNT'])->assertRedirect($home);
        $this->get($home)->assertOk()->assertSee($student->full_name);
    }

    public function test_parents_can_switch_linked_students_and_see_only_their_student_portal_records(): void
    {
        $student = Student::factory()->create(['last_name' => 'Alpha']);
        $sibling = Student::factory()->create(['last_name' => 'Beta']);
        $other = Student::factory()->create();
        $inactive = Student::factory()->create(['status' => StudentStatus::Inactive]);
        $guardian = $this->linkGuardian($student, $sibling, $inactive);
        $guardian->forceFill(['portal_username' => 'family', 'portal_enabled' => true, 'portal_password' => 'parent-password'])->save();
        $current = $this->enrolled($student, 'PARENT101', $this->firstSem);
        $siblingTerm = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        $second = $this->enrolled($sibling, 'SIBLING101', $siblingTerm);
        $unrelated = $this->enrolled($other, 'PRIVATE101', $this->firstSem);
        $assessment = Assessment::query()->create(['enrollment_id' => $current->enrollment_id, 'gross' => 4800, 'net' => 4800, 'assessed_at' => now()]);
        $assessment->lines()->create(['category' => 'tuition', 'description' => 'Tuition', 'rate' => 4800, 'amount' => 4800]);
        $assessment->installments()->create(['sequence' => 1, 'label' => 'First installment', 'due_on' => today(), 'amount' => 4800]);
        $registrar = $this->userWithRole('registrar');
        $grading = app(GradingService::class);
        foreach (['prelim' => 1.25, 'midterm' => 1.5, 'final' => 2.0] as $period => $grade) {
            $grading->encode($current, $period, $grade, $registrar);
        }

        $this->actingAs($guardian, 'parent');
        $this->get(route('parent-portal.home'))->assertOk()
            ->assertSee(['School Year', 'Semester', 'View student', 'PARENT101'])
            ->assertDontSee(['SIBLING101', 'PRIVATE101', $inactive->student_no]);
        foreach (StudentPortalPage::cases() as $screen) {
            $this->get($this->page($screen, $student))->assertOk()->assertSee($screen->label());
            $this->get($this->page($screen, $other))->assertNotFound();
        }
        $this->get($this->page(StudentPortalPage::Enrollment, $sibling, ['school_year' => $this->year->id, 'semester' => $siblingTerm->id]))
            ->assertOk()->assertSee('SIBLING101')->assertDontSee('PARENT101')
            ->assertSee($this->page(StudentPortalPage::Grades, $sibling, ['school_year' => $this->year->id, 'semester' => $siblingTerm->id]));
        $this->get($this->page(StudentPortalPage::Ledger, $student))->assertSee(['Tuition Fee', '4,800.00']);
        $this->get($this->page(StudentPortalPage::PeriodicDues, $student))->assertSee('First installment');
        $this->get($this->page(StudentPortalPage::Grades, $student, ['enrollment' => $unrelated->enrollment_id]))->assertNotFound();
        $this->get($this->page(StudentPortalPage::Grades, $student, ['enrollment' => $second->enrollment_id]))->assertNotFound();
        $this->get($this->page(StudentPortalPage::Grades, $inactive))->assertNotFound();
        $grades = $this->page(StudentPortalPage::Grades, $student);
        $this->get($grades)->assertDontSee('<td>1.25</td>', escape: false);
        $sheets = app(GradeSheetService::class);
        $sheets->verify($sheets->sheetFor($current, 'prelim'), $registrar);
        $this->get($grades)->assertSee('<td>1.25</td>', escape: false);
        $this->get(route('student-portal.home'))->assertRedirect(route('student-portal.login'));

        $guardian->students()->detach($sibling);
        $this->get($this->page(StudentPortalPage::Enrollment, $sibling))->assertNotFound();
    }

    public function test_new_links_invalidate_older_links_and_staff_can_revoke_portal_access(): void
    {
        $guardian = $this->linkGuardian(Student::factory()->create());
        $accounts = app(ParentPortalAccounts::class);
        $expiredLink = $accounts->issueSetupLink($guardian, 'family');
        $this->travel(49)->hours();
        $this->get($expiredLink)->assertNotFound();
        $this->travelBack();
        $oldLink = $accounts->issueSetupLink($guardian, 'family');
        $this->get($oldLink)->assertRedirect(route('parent-portal.setup'));
        $newLink = $accounts->issueSetupLink($guardian, 'family');
        $this->get($oldLink)->assertNotFound();
        $this->post(route('parent-portal.complete-setup'), ['password' => 'parent-password', 'password_confirmation' => 'parent-password'])
            ->assertRedirect(route('parent-portal.login'));

        $this->get($newLink)->assertRedirect(route('parent-portal.setup'));
        $this->post(route('parent-portal.complete-setup'), ['password' => 'parent-password', 'password_confirmation' => 'parent-password'])
            ->assertRedirect(route('parent-portal.home'));

        $this->actingAs($this->userWithRole('super_admin'), 'web');
        Livewire::test(ParentAccounts::class)->callTableAction('revoke', $guardian->fresh())->assertNotified('Parent Portal access revoked');
        $this->assertFalse($guardian->fresh()->portal_enabled);
        $this->app['auth']->forgetGuards();
        $this->get(route('parent-portal.home'))->assertRedirect(route('parent-portal.login'));
        $this->assertGuest('parent');
        $this->post(route('parent-portal.authenticate'), ['username' => 'family', 'password' => 'parent-password'])
            ->assertSessionHasErrors('username');
    }

    private function linkGuardian(Student ...$students): Guardian
    {
        $guardian = Guardian::factory()->create();
        foreach ($students as $student) {
            $guardian->students()->attach($student, ['relationship' => GuardianRelationship::Mother]);
        }

        return $guardian;
    }

    private function enrolled(Student $student, string $code, Term $term): EnrollmentSubject
    {
        $level = $this->level('COL1');
        $section = $term->schoolYear->sections()->create(['grade_level_id' => $level->id, 'name' => $code, 'capacity' => 40]);
        $enrollment = $student->enrollments()->create(['term_id' => $term->id, 'grade_level_id' => $level->id, 'section_id' => $section->id]);
        $subject = Subject::query()->create(['code' => $code, 'name' => $code, 'department' => Department::College, 'units' => 3]);

        return $enrollment->subjects()->create(['subject_id' => $subject->id]);
    }

    /** @param array<string, int> $selection */
    private function page(StudentPortalPage $screen, Student $student, array $selection = []): string
    {
        return route('parent-portal.page', ['screen' => $screen->value, 'student' => $student->id, ...$selection]);
    }
}
