<?php

namespace Tests\Feature\Students;

use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Models\FacultyAttendance;
use App\Modules\Faculty\Models\FacultyRecord;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Enums\StudentPortalPage;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use App\Modules\Students\Services\StudentService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class StudentPortalTest extends RegistrarTestCase
{
    public function test_student_signs_in_with_separate_credentials_and_can_open_every_portal_page(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'student-pass-2026'])->save();
        $login = route('student-portal.login');
        $home = route('student-portal.home');

        $this->get($home)->assertRedirect($login);
        $this->get($login)->assertOk()->assertSee('Student sign in');
        $this->from($login)->post(route('student-portal.authenticate'), ['username' => $student->student_no])->assertSessionHasErrors('password');
        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => 'incorrect'])->assertSessionHasErrors('username');
        $this->assertSame(1, $student->fresh()->portal_failed_attempts);
        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => 'student-pass-2026'])->assertRedirect($home);
        $this->assertSame(0, $student->fresh()->portal_failed_attempts);
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertGuest('web');
        $this->assertGuest('faculty');
        $this->get($home)->assertOk()->assertSee(['Student Account', 'Academic Performance', 'You have no enrollment records yet.']);
        foreach (StudentPortalPage::cases() as $page) {
            $this->get($this->portalPage($page))->assertOk()->assertSee($page->label());
        }
        $this->get(route('student-evaluation.login'))->assertOk();

        $student->update(['status' => StudentStatus::Inactive]);
        $this->app['auth']->forgetGuards();
        $this->get($home)->assertRedirect($login);
        $this->assertGuest('student');
    }

    public function test_registrar_can_reset_the_login_id_password_and_retries_from_student_password(): void
    {
        $student = Student::factory()->create();
        $student->forceFill([
            'portal_username' => 'chosen.login', 'portal_username_display' => 'Chosen.Login',
            'portal_password' => 'initial-portal-password', 'portal_failed_attempts' => 3,
        ])->save();
        $page = StudentPassword::getUrl(panel: 'admin');
        $this->actingAs($this->userWithRole('teacher'), 'web')->get($page)->assertForbidden();
        $this->actingAs($this->userWithRole('registrar'), 'web');
        $this->get($page)->assertOk()->assertSee(['Student Password', 'Student ID']);

        $manager = Livewire::test(StudentPassword::class)->fillForm(['student_id' => $student->id])
            ->assertSee([$student->full_name, 'Number of retries', 'Chosen.Login', 'Personal password set'])
            ->assertDontSee('initial-portal-password')->assertDontSee($student->getAuthPassword());
        $manager->callAction(TestAction::make('resetRetries')->schemaComponent('retryActions', schema: 'content'))->assertNotified('Retry count reset');
        $this->assertSame(0, $student->fresh()->portal_failed_attempts);
        $manager->callAction(TestAction::make('resetLoginId')->schemaComponent('loginIdActions', schema: 'content'))->assertNotified('Login ID reset');
        $this->assertSame($student->student_no, $student->fresh()->portalLoginId());
        $this->assertNull($student->fresh()->portal_username_display);
        $this->assertTrue(Hash::check('initial-portal-password', $student->fresh()->getAuthPassword()));

        $manager->callAction(TestAction::make('resetPassword')->schemaComponent('passwordActions', schema: 'content'))->assertNotified('Student password reset');
        $student->refresh();
        $this->assertTrue($student->portal_requires_setup);
        $this->assertTrue($student->portal_setup_requires_approval);
        $this->assertNull($student->getAuthPassword());
        $this->assertNotNull($student->portal_setup_code_hash);
        $this->assertArrayNotHasKey('portal_password', $student->toArray());
        $this->assertArrayNotHasKey('portal_setup_code_hash', $student->toArray());
        $manager->assertSee(['Default account', 'New credentials required', 'Approve setup'])->assertDontSee('Student Portal setup link');
    }

    public function test_reset_uses_the_student_id_password_and_only_the_approved_browser_can_set_new_credentials(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'initial-student-password'])->save();
        $authenticate = route('student-portal.authenticate');
        $home = route('student-portal.home');

        $this->post($authenticate, ['username' => $student->student_no, 'password' => 'initial-student-password'])->assertRedirect($home);
        $accounts = app(StudentPortalAccounts::class);
        $accounts->resetPassword($student);
        $this->app['auth']->forgetGuards();
        $this->get($home)->assertRedirect(route('student-portal.login'));
        $this->assertGuest('student');
        $setup = route('student-portal.setup');
        $complete = route('student-portal.complete-setup');
        $credentials = ['username' => 'Reset.Student', 'password' => '483205'];
        $this->post($authenticate, ['username' => $student->student_no, 'password' => $student->student_no])->assertRedirect(route('student-portal.setup'));
        $this->assertGuest('student');
        $this->get($setup)->assertOk()->assertSee('Check approval')->assertDontSee('New username');
        $firstReference = session()->get('student_portal_reset_reference');
        $this->assertNotEmpty($firstReference);
        $this->post($complete, $credentials)->assertRedirect($setup);

        $this->actingAs($this->userWithRole('registrar'), 'web');
        $manager = Livewire::test(StudentPassword::class)->fillForm(['student_id' => $student->id]);
        $approval = TestAction::make('approveSetup')->schemaComponent('passwordActions', schema: 'content');
        $manager->callAction($approval, data: ['reference' => 'XXXXXXXXXX'])->assertHasActionErrors(['reference']);
        $manager->callAction($approval, data: ['reference' => $firstReference])->assertHasNoActionErrors()->assertNotified('Student setup approved');
        $this->get($setup)->assertOk()->assertSee('New username');

        $accounts->resetPassword($student->refresh());
        $this->post($complete, $credentials)->assertRedirect($setup);
        $this->get($setup)->assertOk()->assertDontSee('New username');
        $nextReference = session()->get('student_portal_reset_reference');
        $this->assertNotSame($firstReference, $nextReference);
        $manager->callAction($approval, data: ['reference' => $firstReference])->assertHasActionErrors(['reference']);
        $manager->callAction($approval, data: ['reference' => $nextReference])->assertHasNoActionErrors();

        // A new browser that knows the student ID still receives its own unapproved request.
        session()->forget('student_portal_reset_reference');
        $this->get($setup)->assertOk()->assertDontSee('New username');
        $this->post($complete, $credentials)->assertRedirect($setup);
        $this->withSession(['student_portal_reset_reference' => $nextReference]);
        $this->post($complete, $credentials)->assertRedirect($home);
        $this->assertSame($credentials['username'], $student->fresh()->portalLoginId());
        $this->assertFalse($student->fresh()->portal_setup_requires_approval);
    }

    public function test_default_credentials_on_an_existing_account_require_setup_before_portal_access(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => $student->student_no])->save();

        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => $student->student_no])
            ->assertRedirect(route('student-portal.setup'));
        $this->assertGuest('student');
        $this->assertTrue($student->fresh()->portal_setup_requires_approval);
        $this->get(route('student-portal.setup'))->assertOk()->assertSee('Check approval')->assertDontSee('New username');
    }

    public function test_admission_defaults_open_only_setup_and_are_replaced_with_the_students_own_credentials(): void
    {
        $setupToken = StudentPortalAccounts::newSetupToken();
        $student = app(StudentService::class)->register(['last_name' => 'Santos', 'first_name' => 'Jules', 'sex' => 'female'], setupToken: $setupToken);
        $other = Student::factory()->create();
        $other->forceFill(['portal_username' => 'taken.login'])->save();

        $this->assertTrue($student->portal_requires_setup);
        $this->assertSame($student->student_no, $student->portalLoginId());
        $this->assertSame(hash('sha256', $setupToken), $student->portal_setup_code_hash);
        $setup = route('student-portal.setup');
        $login = route('student-portal.login');
        $authenticate = route('student-portal.authenticate');
        $complete = route('student-portal.complete-setup');
        $home = route('student-portal.home');
        $credentials = ['username' => '7 | Niño & Ω', 'password' => 'a! 3#É'];
        $link = StudentPortalAccounts::setupLink($student, $setupToken);

        $this->post($complete, $credentials)->assertRedirect($login);
        $this->post($authenticate, ['username' => $student->student_no, 'password' => $student->student_no])->assertRedirect($setup);
        $this->get($setup)->assertOk()->assertSee('Open the private setup link')->assertDontSee('New username');
        $this->get($this->portalPage(StudentPortalPage::Ledger))->assertRedirect($login);
        $this->assertGuest('student');
        $this->post($complete, $credentials)->assertRedirect($setup);
        $this->get(StudentPortalAccounts::setupLink($student, str_repeat('x', 32)))->assertNotFound();
        $this->get(StudentPortalAccounts::setupLink($other, $setupToken))->assertNotFound();
        $this->get($link)->assertRedirect($setup)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($setup)->assertOk()->assertSee(['New username', 'New password'])
            ->assertDontSee('name="setup_code"', escape: false)->assertDontSee('name="password_confirmation"', escape: false);
        $this->post($complete, [...$credentials, 'username' => 'TAKEN.LOGIN'])->assertSessionHasErrors('username');
        $this->post($complete, [...$credentials, 'username' => $other->student_no])->assertSessionHasErrors('username');
        $this->post($complete, [...$credentials, 'password' => 'a! 3#'])->assertSessionHasErrors('password');
        $this->post($complete, $credentials)->assertRedirect($home);
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertFalse($student->fresh()->portal_requires_setup);
        $this->assertNull($student->fresh()->portal_setup_code_hash);
        $this->assertSame($credentials['username'], $student->fresh()->portalLoginId());
        $this->get($link)->assertNotFound();
        $this->post(route('student-portal.logout'))->assertRedirect($login);

        $this->post($authenticate, ['username' => $student->student_no, 'password' => $student->student_no])->assertSessionHasErrors('username');
        $this->post($authenticate, ['username' => '7 | niño & ω', 'password' => $credentials['password']])->assertRedirect($home);
        $this->get($home)->assertOk();
        $this->post($complete, $credentials)->assertRedirect($login);
    }

    public function test_enrollment_account_schedule_and_attendance_use_only_the_students_records(): void
    {
        $student = Student::factory()->create();
        $other = Student::factory()->create();
        [$own, $line] = $this->enrolled($student, 'PORT101');
        [$foreign, $foreignLine] = $this->enrolled($other, 'PORT202');
        $teacher = $this->userWithRole('teacher');
        $movedSection = $this->section($own->gradeLevel, 'Assigned LAB 1');
        $line->update(['section_id' => $movedSection->id]);
        $class = ClassSchedule::query()->create([
            'term_id' => $own->term_id, 'section_id' => $movedSection->id, 'subject_id' => $line->subject_id,
            'days' => ['M'], 'time_from' => '08:00', 'time_to' => '09:00', 'component' => 'lec',
        ]);
        foreach ([[$line, 'present'], [$foreignLine, 'absent']] as [$subject, $status]) {
            FacultyAttendance::query()->create([
                'class_schedule_id' => $class->id, 'enrollment_subject_id' => $subject->id, 'recorded_by' => $teacher->id,
                'attendance_date' => today(), 'status' => $status,
            ]);
        }
        $assessment = Assessment::query()->create(['enrollment_id' => $own->id, 'gross' => 4800, 'net' => 4800, 'assessed_at' => now()]);
        $assessment->lines()->create(['category' => 'tuition', 'description' => 'Tuition', 'rate' => 4800, 'amount' => 4800]);
        $assessment->installments()->create(['sequence' => 1, 'label' => 'First installment', 'due_on' => today(), 'amount' => 4800]);
        foreach ([[$student, '08:17', 'in'], [$other, '09:39', 'out']] as [$person, $time, $direction]) {
            BiometricEnrollment::query()->create(['student_id' => $person->id])->punches()->create([
                'work_date' => today(), 'punched_at' => today()->toDateString().' '.$time.':00', 'direction' => $direction,
            ]);
        }

        foreach ([[$student, FacultyPage::AcademicAchievements, 'Academic award'], [$student, FacultyPage::Fieldwork, 'Internship placement'],
            [$student, FacultyPage::EncodeReferral, 'Private referral'], [$other, FacultyPage::AcademicAchievements, 'Other award']] as [$person, $kind, $title]) {
            FacultyRecord::query()->create([
                'student_id' => $person->id, 'class_schedule_id' => $class->id, 'created_by' => $teacher->id,
                'kind' => $kind, 'title' => $title, 'recorded_on' => today(), 'details' => 'Sample record',
            ]);
        }

        $this->actingAs($student, 'student');
        $this->get($this->portalPage(StudentPortalPage::Enrollment))->assertOk()->assertSee('PORT101')->assertDontSee('PORT202');
        $this->get($this->portalPage(StudentPortalPage::Ledger))->assertOk()->assertSee(['Tuition Fee', '4,800.00']);
        $this->get($this->portalPage(StudentPortalPage::PeriodicDues))->assertOk()->assertSee(['First installment', '4,800.00']);
        $this->get($this->portalPage(StudentPortalPage::Ledger, $foreign))->assertNotFound();
        $this->get($this->portalPage(StudentPortalPage::Grades, $foreign))->assertNotFound();
        $this->get($this->portalPage(StudentPortalPage::ClassAssignment))->assertOk()->assertSee(['Assigned LAB 1', '8:00 AM - 9:00 AM']);
        $this->get($this->portalPage(StudentPortalPage::ClassAttendance))->assertOk()->assertSee('Present')->assertDontSee('Absent');
        $this->get($this->portalPage(StudentPortalPage::CampusAttendance))->assertOk()->assertSee(['8:17 AM', 'Time In'])->assertDontSee('9:39 AM');
        $this->get($this->portalPage(StudentPortalPage::Awards))->assertOk()->assertSee('Academic award')->assertDontSee('Other award')->assertDontSee('Private referral');
        $this->get($this->portalPage(StudentPortalPage::Fieldwork))->assertOk()->assertSee('Internship placement');
    }

    public function test_grades_and_checklist_wait_for_registrar_verification_and_release(): void
    {
        $student = Student::factory()->create();
        $registrar = $this->userWithRole('registrar');
        [$enrollment, $line] = $this->enrolled($student, 'PORT302');
        $program = $this->program('PORT-BS', Department::College);
        $curriculum = $this->curriculum($enrollment->gradeLevel, TermType::FirstSemester, ['PORT302'], $program);
        $student->update(['curriculum_id' => $curriculum->id]);
        $grading = app(GradingService::class);
        $sheets = app(GradeSheetService::class);
        $grades = ['prelim' => '98', 'midterm' => '94', 'final' => '94'];
        foreach ($grades as $period => $value) {
            $grading->encode($line, $period, $value, $registrar);
        }

        $this->actingAs($student, 'student');
        $url = $this->portalPage(StudentPortalPage::Grades);
        $checklist = $this->portalPage(StudentPortalPage::Checklist);
        $this->get($url)->assertOk()->assertDontSee('98.00')->assertDontSee('<td>1.25</td>', escape: false);
        $this->get($checklist)->assertOk()->assertSee('PORT302')->assertDontSee('<td>1.25</td>', escape: false)->assertDontSee('Passed');

        $sheets->release($enrollment->term, Department::College, 'prelim', $registrar);
        $this->get($url)->assertOk()->assertDontSee('98.00');
        $sheets->verify($sheets->sheetFor($line, 'prelim'), $registrar);
        $this->get($url)->assertOk()->assertSee('98.00')->assertDontSee('94.00')->assertDontSee('<td>1.25</td>', escape: false);

        foreach (['midterm', 'final'] as $period) {
            $sheets->verify($sheets->sheetFor($line, $period), $registrar);
        }
        $this->get($url)->assertOk()->assertDontSee('94.00')->assertDontSee('<td>1.25</td>', escape: false);
        foreach (['midterm', 'final'] as $period) {
            $sheets->release($enrollment->term, Department::College, $period, $registrar);
        }
        $this->get($url)->assertOk()->assertSee(['98.00', '94.00', 'Passed'])->assertSee('<td>1.25</td>', escape: false);
        $this->get($checklist)->assertOk()->assertSee('Passed')->assertSee('<td>1.25</td>', escape: false);

        $sheets->withdrawRelease($enrollment->term, Department::College, 'final');
        $this->get($url)->assertOk()->assertDontSee('<td>1.25</td>', escape: false);
        $this->get($checklist)->assertOk()->assertDontSee('Passed');
    }

    /** @return array{Enrollment, EnrollmentSubject} */
    private function enrolled(Student $student, string $code): array
    {
        $level = $this->level('COL1');
        $enrollment = $student->enrollments()->create([
            'term_id' => $this->firstSem->id, 'grade_level_id' => $level->id, 'section_id' => $this->section($level, $code)->id,
        ]);
        $subject = Subject::query()->create(['code' => $code, 'name' => 'Portal course '.$code, 'department' => Department::College, 'units' => 3]);

        return [$enrollment, $enrollment->subjects()->create(['subject_id' => $subject->id])];
    }

    private function portalPage(StudentPortalPage $page, ?Enrollment $enrollment = null): string
    {
        return route('student-portal.page', array_filter(['screen' => $page->value, 'enrollment' => $enrollment?->id]));
    }
}
