<?php

namespace Tests\Feature\Students;

use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Models\FacultyAttendance;
use App\Modules\Faculty\Models\FacultyRecord;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\RegistrarMessage;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Enums\Regularity;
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
    public function test_message_system_messages_show_after_login_and_on_the_dashboard(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'student-pass-2026'])->save();
        RegistrarMessage::query()->create(['student_id' => $student->id, 'body' => 'Lacking: Form 137 and Good Moral.', 'starts_on' => today()->subDay(),
            'targets' => ['on_logon'], 'is_active' => true]);
        RegistrarMessage::query()->create(['student_id' => $student->id, 'body' => 'TOR request ready.', 'starts_on' => today()->subDay(),
            'targets' => ['tor'], 'is_active' => true]);
        RegistrarMessage::query()->create(['student_id' => $student->id, 'body' => 'Expired notice.', 'starts_on' => today()->subMonth(),
            'ends_on' => today()->subDay(), 'targets' => ['on_logon'], 'is_active' => true]);
        RegistrarMessage::query()->create(['student_id' => Student::factory()->create()->id, 'body' => 'Someone else.', 'starts_on' => today()->subDay(),
            'targets' => ['on_logon'], 'is_active' => true]);

        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => 'student-pass-2026'])
            ->assertRedirect(route('student-portal.home'));
        $this->get(route('student-portal.home'))->assertOk()
            ->assertSee(['Messages from the Registrar', 'Lacking: Form 137 and Good Moral.', 'TOR request ready.'])
            ->assertDontSee(['Expired notice.', 'Someone else.']);
    }

    public function test_student_signs_in_with_separate_credentials_and_can_open_every_portal_page(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'student-pass-2026'])->save();
        $login = route('student-portal.login');
        $home = route('student-portal.home');

        $this->get($home)->assertRedirect($login);
        $this->get($login)->assertRedirect(route('filament.admin.auth.login')); // the one sign-in page
        $this->from($login)->post(route('student-portal.authenticate'), ['username' => $student->student_no])->assertSessionHasErrors('password');
        $this->post(route('student-portal.authenticate'), ['username' => $student->student_no, 'password' => 'incorrect'])->assertSessionHasErrors('username');
        $this->assertSame(1, $student->fresh()->portal_failed_attempts);
        $this->post(route('student-portal.authenticate'), ['account' => 'student', 'username' => $student->student_no, 'password' => 'student-pass-2026'])->assertRedirect($home);
        $this->assertSame(0, $student->fresh()->portal_failed_attempts);
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertGuest('web');
        $this->assertGuest('faculty');
        $this->get($home)->assertOk()->assertSee(['Student Account', 'Academic Performance', 'You have no enrollment records yet.']);
        foreach (StudentPortalPage::cases() as $page) {
            $this->get($this->portalPage($page))->assertOk()->assertSee($page->label());
        }
        $this->get(route('student-evaluation.login'))->assertRedirect(route('student-evaluation.index')); // signed in on the portal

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
        $this->assertNotNull($student->getAuthPassword());
        $this->assertFalse(Hash::check($student->student_no, $student->getAuthPassword()));
        $this->assertNull($student->portal_setup_code_hash);
        $this->assertArrayNotHasKey('portal_password', $student->toArray());
        $this->assertArrayNotHasKey('portal_setup_code_hash', $student->toArray());
        $manager->assertSee(['Temporary password', 'New credentials required'])->assertDontSee('Approve setup');
    }

    public function test_temporary_password_allows_direct_setup_and_is_replaced_with_new_credentials(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_username' => 'previous.login', 'portal_password' => 'initial-student-password'])->save();
        $login = route('student-portal.login');
        $authenticate = route('student-portal.authenticate');
        $home = route('student-portal.home');
        $setup = route('student-portal.setup');
        $complete = route('student-portal.complete-setup');
        $username = $student->portalLoginId();
        $credentials = ['username' => 'Reset.Student', 'password' => '483205'];

        $this->post($authenticate, ['username' => $username, 'password' => 'initial-student-password'])->assertRedirect($home);
        $accounts = app(StudentPortalAccounts::class);
        $firstTemporaryPassword = $accounts->resetPassword($student);
        $this->app['auth']->forgetGuards();
        $this->get($home)->assertRedirect($login);
        $this->assertGuest('student');
        $this->from($login)->post($authenticate, ['username' => $username, 'password' => $student->student_no])->assertSessionHasErrors('username');
        $this->post($authenticate, ['username' => $username, 'password' => $firstTemporaryPassword])->assertRedirect($setup);
        $this->assertGuest('student');
        $this->get($home)->assertRedirect($login);
        $this->get($setup)->assertOk()->assertSee(['New username', 'New password'])->assertDontSee('Check approval');

        $temporaryPassword = $accounts->resetPassword($student);
        $this->post($complete, $credentials)->assertRedirect($setup);
        $this->get($setup)->assertOk()->assertSee('latest temporary password')->assertDontSee('New username');
        $this->from($login)->post($authenticate, ['username' => $username, 'password' => $firstTemporaryPassword])->assertSessionHasErrors('username');
        $this->post($authenticate, ['username' => $username, 'password' => $temporaryPassword])->assertRedirect($setup);
        $this->get($setup)->assertOk()->assertSee(['New username', 'New password']);
        $this->from($setup)->post($complete, [...$credentials, 'password' => $temporaryPassword])->assertSessionHasErrors('password');
        $this->post($complete, $credentials)->assertRedirect($home);
        $this->assertAuthenticatedAs($student, 'student');
        $this->assertSame($credentials['username'], $student->fresh()->portalLoginId());
        $this->assertFalse($student->fresh()->portal_requires_setup);

        $this->post(route('student-portal.logout'))->assertRedirect($login);
        $this->from($login)->post($authenticate, ['username' => $credentials['username'], 'password' => $temporaryPassword])->assertSessionHasErrors('username');
        $this->post($authenticate, $credentials)->assertRedirect($home);
    }

    public function test_default_credentials_on_an_existing_account_require_setup_before_portal_access(): void
    {
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => $student->student_no])->save();

        $login = route('student-portal.login');
        $credentials = ['username' => $student->student_no, 'password' => $student->student_no];
        $this->from($login)->post(route('student-portal.authenticate'), $credentials)
            ->assertSessionHasErrors(['password' => 'Ask the school to issue a temporary password.']);

        $student->forceFill(['portal_password' => null, 'portal_requires_setup' => true])->save();
        $this->post(route('student-portal.authenticate'), $credentials)
            ->assertSessionHasErrors(['password' => 'Ask the school to issue a temporary password.']);

        $this->assertGuest('student');
        $this->get(route('student-portal.setup'))->assertRedirect($login);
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

    public function test_enrollment_pages_separate_school_year_and_semester_and_keep_the_selection_in_sidebar_links(): void
    {
        $student = Student::factory()->create();
        $previousYear = SchoolYear::query()->create(['name' => '2025-2026', 'starts_on' => '2025-06-16', 'ends_on' => '2026-04-30']);
        $previousSemester = $previousYear->terms()->create(['type' => TermType::FirstSemester]);
        $secondSemester = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        $foreignSemester = $this->year->terms()->create(['type' => TermType::Summer]);
        [$firstEnrollment] = $this->enrolled($student, 'FIRST101');
        $this->enrolled($student, 'SECOND101', $secondSemester);
        $this->enrolled($student, 'PAST101', $previousSemester);
        $this->enrolled(Student::factory()->create(), 'FOREIGN101', $foreignSemester);
        $this->actingAs($student, 'student');

        $filters = ['school_year' => $this->year->id, 'semester' => $secondSemester->id];
        $this->get(route('student-portal.page', ['screen' => 'enrollment', ...$filters]))->assertOk()
            ->assertSee(['School Year', 'Semester', '2025-2026', '2026-2027', '2nd Semester', 'SECOND101'])
            ->assertSee(['name="school_year"', 'name="semester"'], escape: false)
            ->assertSee(route('student-portal.page', ['screen' => 'grading-per-exam-period', ...$filters]))
            ->assertDontSee('FIRST101')->assertDontSee('PAST101')->assertDontSee('FOREIGN101')->assertDontSee('Summer');

        $this->get(route('student-portal.page', ['screen' => 'enrollment', 'school_year' => $previousYear->id]))->assertOk()->assertSee('PAST101');
        $this->get($this->portalPage(StudentPortalPage::Enrollment, $firstEnrollment))->assertOk()->assertSee('FIRST101');
        $this->get(route('student-portal.page', ['screen' => 'enrollment', 'school_year' => $previousYear->id, 'semester' => $secondSemester->id]))
            ->assertNotFound();
        $this->get(route('student-portal.page', ['screen' => 'enrollment', 'school_year' => $this->year->id, 'semester' => $foreignSemester->id]))
            ->assertNotFound();
    }

    public function test_exam_grades_appear_when_verified_and_the_checklist_uses_released_results(): void
    {
        $student = Student::factory()->create();
        $registrar = $this->userWithRole('registrar');
        [$enrollment, $line] = $this->enrolled($student, 'PORT302');
        $program = $this->program('PORT-BS', Department::College);
        $curriculum = $this->curriculum($enrollment->gradeLevel, TermType::FirstSemester, ['PORT302'], $program);
        $student->update(['curriculum_id' => $curriculum->id]);
        $grading = app(GradingService::class);
        $sheets = app(GradeSheetService::class);
        $grades = ['prelim' => $this->collegePercent(1.00), 'midterm' => $this->collegePercent(1.50), 'final' => $this->collegePercent(2.50)];
        foreach ($grades as $period => $value) {
            $grading->encode($line, $period, $value, $registrar);
        }
        $cell = fn (float|string $grade): string => '<td>'.number_format((float) $grade, 2).'</td>';
        $final = $cell($line->fresh()->final_grade);
        $checklistGrade = '<span class="checklist-grade">'.number_format((float) $line->fresh()->final_grade, 2).'</span>';

        $this->actingAs($student, 'student');
        $url = $this->portalPage(StudentPortalPage::Grades);
        $checklist = $this->portalPage(StudentPortalPage::Checklist);
        $this->get($url)->assertOk()->assertDontSee([$cell($grades['prelim']), $cell($grades['midterm']), $cell($grades['final']), $final], escape: false);
        $this->get($checklist)->assertOk()->assertSee('PORT302')->assertDontSee($checklistGrade, escape: false)->assertDontSee('Passed')
            ->assertViewHas('checklist', fn (array $report): bool => $report['average'] === null && (float) $report['terms'][0]['units_credited'] === 0.0);

        $sheets->verify($sheets->sheetFor($line, 'prelim'), $registrar); // the class as a whole, every period
        $this->get($url)->assertOk()->assertSeeInOrder([$cell($grades['prelim']), $cell($grades['midterm']), $cell($grades['final']), $final], escape: false)->assertSee('Passed');
        $this->get($checklist)->assertOk()->assertDontSee('Passed');

        foreach (array_keys($grades) as $period) {
            $sheets->release($enrollment->term, Department::College, $period, $registrar);
        }
        $this->get($checklist)->assertOk()->assertSee('Passed')->assertSee($checklistGrade, escape: false);

        $sheets->withdrawRelease($enrollment->term, Department::College, 'final');
        $this->get($url)->assertOk()->assertSee($final, escape: false);
        $this->get($checklist)->assertOk()->assertDontSee('Passed')->assertDontSee($checklistGrade, escape: false)
            ->assertViewHas('checklist', fn (array $report): bool => $report['average'] === null && (float) $report['terms'][0]['units_credited'] === 0.0);

        $sheets->returnToTeacher($sheets->sheetFor($line, 'final'), 'Check the final exam score.');
        $this->get($url)->assertOk()->assertDontSee([$cell($grades['final']), $final], escape: false);
    }

    public function test_checklist_shows_residency_summary_and_credits_by_curriculum_term(): void
    {
        $student = Student::factory()->create(['regularity' => Regularity::Irregular]);
        $registrar = $this->userWithRole('registrar');
        $secondSemester = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        [$firstEnrollment, $partial] = $this->enrolled($student, 'RES101');
        [, $failed] = $this->enrolled($student, 'RES102', $secondSemester);
        $partial->subject->update(['lec_units' => 2, 'lab_units' => 1]);
        $partial->update(['part' => 'lec']);

        $program = $this->program('RES-BS', Department::College);
        $curriculum = $this->curriculum($firstEnrollment->gradeLevel, TermType::FirstSemester, ['RES101'], $program);
        $this->curriculum($firstEnrollment->gradeLevel, TermType::SecondSemester, ['RES102', 'RES103'], $program, $curriculum);
        $student->update(['program_id' => $program->id, 'curriculum_id' => $curriculum->id]);

        $grading = app(GradingService::class);
        $sheets = app(GradeSheetService::class);
        $periods = array_keys($grading->periods(Department::College, $this->year->id));
        foreach ([[$partial, 2.0], [$failed, 5.0]] as [$line, $grade]) {
            foreach ($periods as $period) {
                $grading->encode($line, $period, $this->collegePercent($grade), $registrar);
            }
            foreach ($periods as $period) {
                $sheet = $sheets->sheetFor($line, $period);
                if ($sheet->status !== GradeSheetStatus::Verified) {
                    $sheets->verify($sheet, $registrar);
                }
                $sheets->release($line->enrollment->term, Department::College, $period, $registrar);
            }
        }

        $response = $this->actingAs($student, 'student')->get($this->portalPage(StudentPortalPage::Checklist));
        $response->assertOk()->assertSee(['Student Residency Evaluation', 'Curriculum Residency Evaluation', $student->student_no,
            $student->full_name, 'RES-BS', '2018-2019', $firstEnrollment->gradeLevel->name, 'Irregular', '3.80']);
        $response->assertSeeInOrder(['1st Semester', 'RES101', 'Passed · Partial credit', 'Total required units',
            'Total units credited', '2nd Semester', 'RES102', 'Failed', 'RES103', 'Total required units', 'Total units credited']);
        $response->assertSee(['<tr class="checklist-partial">', '<tr class="checklist-failed">'], escape: false);

        $report = $response->viewData('checklist');
        $this->assertEquals(9, $report['totals']['units_required']);
        $this->assertEquals(5, $report['units_taken']);
        $this->assertEquals([3, 6], array_column($report['terms'], 'units'));
        $this->assertEquals([2, 0], array_column($report['terms'], 'units_credited'));
        $this->assertSame([0.0, null], array_column($report['terms'][1]['rows'], 'credit_earned'));
    }

    /** @return array{Enrollment, EnrollmentSubject} */
    private function enrolled(Student $student, string $code, ?Term $term = null): array
    {
        $level = $this->level('COL1');
        $term ??= $this->firstSem;
        $section = $term->schoolYear->sections()->create(['grade_level_id' => $level->id, 'name' => $code, 'capacity' => 40]);
        $enrollment = $student->enrollments()->create([
            'term_id' => $term->id, 'grade_level_id' => $level->id, 'section_id' => $section->id,
        ]);
        $subject = Subject::query()->create(['code' => $code, 'name' => 'Portal course '.$code, 'department' => Department::College, 'units' => 3]);

        return [$enrollment, $enrollment->subjects()->create(['subject_id' => $subject->id])];
    }

    private function portalPage(StudentPortalPage $page, ?Enrollment $enrollment = null): string
    {
        return route('student-portal.page', array_filter(['screen' => $page->value, 'enrollment' => $enrollment?->id]));
    }
}
