<?php

namespace Tests\Feature\Faculty;

use App\Filament\Auth\Login;
use App\Models\User;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\Faculty\Models\FacultyRecord;
use App\Modules\Faculty\Services\FacultyGradeSheet;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\GradingSetupService;
use App\Modules\Registrar\Services\SignatoryService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Registrar\RegistrarTestCase;

class FacultyPortalTest extends RegistrarTestCase
{
    public function test_teacher_uses_a_separate_login_and_sees_all_faculty_pages(): void
    {
        $login = route('filament.faculty.auth.login');
        $workspace = FacultyWorkspace::getUrl(panel: 'faculty');
        $teacher = $this->userWithRole('teacher');
        $this->get($workspace)->assertRedirect($login);
        // No Faculty sign-in form of its own: the one sign-in page, which sends faculty to the Faculty Portal.
        $this->get($login)->assertRedirect(route('filament.admin.auth.login'));

        Filament::setCurrentPanel('admin');
        Livewire::test(Login::class)->fillForm(['username' => $teacher->username, 'password' => 'password'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect(Filament::getPanel('faculty')->getUrl());
        $this->assertAuthenticatedAs($teacher, 'web');
        $this->get($login)->assertRedirect();
        $this->assertAuthenticatedAs($teacher, 'faculty');
        $this->get(route('filament.faculty.home'))->assertRedirect($workspace);

        $this->get($workspace)->assertOk()->assertSee([
            FacultyPage::CLASS_MANAGEMENT, FacultyPage::STUDENT_PERFORMANCE, FacultyPage::STUDENT_REFERRAL,
            ...array_map(fn (FacultyPage $page): string => $page->label(), FacultyPage::cases()),
        ]);
        foreach (FacultyPage::cases() as $page) {
            $this->get(FacultyWorkspace::getUrl(['screen' => $page->value], panel: 'faculty'))->assertOk();
        }
    }

    public function test_administration_and_faculty_share_a_sign_in(): void
    {
        $adminLogin = route('filament.admin.auth.login');
        $facultyLogin = route('filament.faculty.auth.login');

        // Signed in on Faculty with an account that may also use Administration: the Administration tab opens it.
        $both = $this->userWithRole('super_admin');
        $both->assignRole('teacher');
        $this->actingAs($both, 'faculty');
        $this->get($adminLogin)->assertRedirect(url('/admin'));
        $this->assertAuthenticatedAs($both, 'web');
        $this->get(url('/admin'))->assertOk();

        // And the other way round.
        auth()->guard('faculty')->logout();
        $this->get($facultyLogin)->assertRedirect();
        $this->assertAuthenticatedAs($both, 'faculty');

        // An inactive account is not carried over to Administration.
        auth()->guard('web')->logout();
        auth()->guard('faculty')->logout();
        $inactive = $this->userWithRole('teacher');
        $this->actingAs($inactive, 'faculty');
        $inactive->update(['is_active' => false]);
        $this->get($adminLogin)->assertOk()->assertSee('Welcome back');
        $this->assertGuest('web');

        // A registrar (no teacher role) is not signed in on Faculty: sent to the one sign-in page.
        auth()->guard('faculty')->logout();
        $registrar = $this->userWithRole('registrar');
        $this->actingAs($registrar, 'web');
        $this->get($facultyLogin)->assertRedirect($adminLogin);
        $this->assertGuest('faculty');
    }

    public function test_teachers_with_administration_pages_see_the_faculty_module_there(): void
    {
        $teacher = $this->userWithRole('teacher');
        $teacher->givePermissionTo(Permission::findOrCreate('page.registrar.enrollments'));
        $gradeSheets = FacultyWorkspace::getUrl(['screen' => FacultyPage::Grades->value], panel: 'admin');

        $this->actingAs($teacher, 'web')->get(url('/admin'))->assertOk()
            ->assertSee(FacultyPage::MODULE)->assertSee(FacultyPage::Grades->label())
            ->assertSee('href="'.$gradeSheets.'"', escape: false);

        // The faculty page opens inside Administration: the other modules stay in the sidebar.
        $this->get($gradeSheets)->assertOk()->assertSee(FacultyPage::Grades->label())->assertSee('Advise a student');
        $this->assertGuest('faculty');
        foreach (FacultyPage::cases() as $page) {
            $this->get(FacultyWorkspace::getUrl(['screen' => $page->value], panel: 'admin'))->assertOk();
        }

        // Staff without the Teacher role do not see it, and cannot open it.
        $this->actingAs($this->userWithRole('registrar'), 'web')->get(url('/admin'))->assertOk()
            ->assertDontSee(FacultyPage::Grades->label());
        $this->get($gradeSheets)->assertForbidden();
    }

    public function test_other_roles_and_inactive_teachers_cannot_open_the_faculty_workspace(): void
    {
        $workspace = FacultyWorkspace::getUrl(panel: 'faculty');
        $this->actingAs($this->userWithRole('registrar'), 'faculty')->get($workspace)->assertForbidden();
        $teacher = $this->userWithRole('teacher');
        $teacher->update(['is_active' => false]);
        $this->actingAs($teacher, 'faculty')->get($workspace)->assertForbidden();
    }

    public function test_teacher_records_class_materials_and_attendance_for_an_assigned_student(): void
    {
        $teacher = $this->userWithRole('teacher');
        [$class, $studentSubject] = $this->classAndStudent($teacher, 'FAC101');
        $this->actingAs($teacher, 'faculty');
        Filament::setCurrentPanel('faculty');

        $syllabus = $this->page(FacultyPage::Syllabus)->fillForm(['class_id' => $class->id])
            ->fillForm(['title' => 'Course orientation', 'details' => 'Introduction and course outcomes', 'recorded_on' => '2026-12-07'])
            ->call('save')->assertHasNoFormErrors()->assertNotified('Record saved');
        $record = FacultyRecord::query()->sole();
        $syllabus->assertCanSeeTableRecords([$record])
            ->callAction(TestAction::make('edit')->table($record), data: ['title' => 'Updated course outline'])
            ->assertHasNoActionErrors();
        $this->assertSame('Updated course outline', $record->fresh()->title);

        foreach ([FacultyPage::LessonPlan, FacultyPage::Assignments] as $screen) {
            $this->page($screen)->fillForm(['class_id' => $class->id])
                ->fillForm(['title' => $screen->label(), 'details' => 'Class work for this subject', 'recorded_on' => '2026-12-07'])
                ->call('save')->assertHasNoFormErrors()->assertNotified('Record saved');
        }

        $this->page(FacultyPage::Attendance)->fillForm(['class_id' => $class->id])
            ->fillForm(['attendance_date' => today()->toDateString(), "attendance.{$studentSubject->id}" => 'present'])
            ->call('save')->assertHasNoFormErrors()->assertNotified('Attendance saved');
        $this->assertDatabaseHas('faculty_attendance', [
            'class_schedule_id' => $class->id, 'enrollment_subject_id' => $studentSubject->id, 'status' => 'present',
        ]);
    }

    public function test_grade_sheet_displays_the_class_details_and_supports_entering_and_correcting_grades_from_the_roster(): void
    {
        $teacher = $this->userWithRole('teacher');
        [$class, $studentSubject] = $this->classAndStudent($teacher, 'FAC105');
        [, $otherSubject] = $this->classAndStudent($teacher, 'FAC106');
        $room = Room::query()->create(['building' => 'Main Building', 'floor' => '2nd floor', 'code' => '205', 'type' => 'classroom']);
        $class->update(['room_id' => $room->id]);
        $studentSubject->enrollment->update(['program_id' => $this->program('BSIT', Department::College)->id]);
        $completedEnrollment = $studentSubject->enrollment->replicate();
        $completedEnrollment->fill(['student_id' => Student::factory()->create()->id, 'status' => EnrollmentStatus::Completed])->save();
        $completedSubject = $completedEnrollment->subjects()->create(['subject_id' => $class->subject_id, 'final_grade' => 2.25, 'remark' => 'passed']);
        $this->actingAs($teacher, 'faculty');
        Filament::setCurrentPanel('faculty');

        [$period, $nextPeriod] = array_keys(app(GradingService::class)->periods(Department::College, $this->year->id));
        $gradeSheet = $this->page(FacultyPage::Grades)
            ->assertSeeInOrder(['School Year', 'Semester', 'Section Handled', 'Subject Handled', 'Grades for'])
            ->assertFormFieldIsDisabled('class_id')
            ->fillForm(['section_id' => $class->section_id, 'class_id' => $class->id])
            ->assertSee(['Instructor', $class->instructor->full_name, $class->subject->name, 'Room Number', 'Main Building', $class->schedule_text, 'Credit Earned'])
            ->assertCanSeeTableRecords([$studentSubject, $completedSubject])->assertCanNotSeeTableRecords([$otherSubject])
            ->assertSeeHtml("wire:model=\"grades.{$studentSubject->id}\"")
            ->assertDontSeeHtml("wire:model=\"grades.{$completedSubject->id}\"") // completed enrollments aren't graded here
            ->assertActionDoesNotExist(TestAction::make('encodeGrade')->table($studentSubject))
            ->assertFormSet(['period' => $period]);

        // Grades are typed in the roster and saved with Save; a changed recorded grade asks for the reason.
        $save = TestAction::make('saveGrades')->table();
        $gradeSheet->set("grades.{$studentSubject->id}", '1.75')->callAction($save)->assertNotified('Grades saved');
        $this->assertDatabaseHas('grades', ['enrollment_subject_id' => $studentSubject->id, 'period' => $period, 'grade' => 1.75, 'encoded_by' => $teacher->id]);
        $gradeSheet->assertSet("grades.{$studentSubject->id}", '1.75')->set("grades.{$studentSubject->id}", '1.50')
            ->mountAction($save)->callMountedAction()->assertHasFormErrors(['change_reason' => 'required']);
        $gradeSheet->fillForm(['change_reason' => 'Corrected class record'])->callMountedAction()->assertNotified('Grades saved');
        $this->assertDatabaseHas('grades', ['enrollment_subject_id' => $studentSubject->id, 'grade' => 1.50, 'change_reason' => 'Corrected class record']);

        $gradeSheet->fillForm(['period' => $nextPeriod])->assertSet("grades.{$studentSubject->id}", '')
            ->set("grades.{$studentSubject->id}", '85')->callAction($save)
            ->assertNotified('Grades not saved')->assertHasErrors(["grades.{$studentSubject->id}"]);
        $this->assertDatabaseMissing('grades', ['enrollment_subject_id' => $studentSubject->id, 'period' => $nextPeriod]);
        $studentSubject->update(['final_grade' => 1.5]);
        $this->page(FacultyPage::FinalGrades)->fillForm(['class_id' => $class->id])
            ->assertSee($studentSubject->enrollment->student->full_name)->assertSee('1.50');
    }

    public function test_assigned_classes_in_grade_sheets_and_reports_follow_the_selected_school_year_and_semester(): void
    {
        $teacher = $this->userWithRole('teacher');
        $previousYear = SchoolYear::query()->create(['name' => '2025-2026', 'starts_on' => '2025-06-15', 'ends_on' => '2026-04-30']);
        $previousTerm = $previousYear->terms()->create(['type' => TermType::FirstSemester]);
        $secondSem = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        [$firstClass, $firstStudent] = $this->classAndStudent($teacher, 'FAC201');
        [$secondClass] = $this->classAndStudent($teacher, 'FAC202', term: $secondSem);
        [$previousClass, $previousStudent] = $this->classAndStudent($teacher, 'FAC203', term: $previousTerm);
        $this->classAndStudent($this->userWithRole('teacher'), 'FAC204');
        $this->actingAs($teacher, 'faculty');
        Filament::setCurrentPanel('faculty');

        foreach ([FacultyPage::FinalGrades, FacultyPage::Transcript, FacultyPage::Checklist, FacultyPage::Attendance] as $screen) {
            $this->page($screen)->assertSeeInOrder(['School Year', 'Semester', 'Assigned Class'])
                ->assertFormSet(['school_year_id' => $this->year->id, 'term_id' => $this->firstSem->id])
                ->assertFormFieldExists('class_id', fn (Select $field): bool => array_keys($field->getOptions()) === [$firstClass->id])
                ->set('data.term_id', $secondSem->id)
                ->assertFormFieldExists('class_id', fn (Select $field): bool => array_keys($field->getOptions()) === [$secondClass->id]);
        }

        $this->page(FacultyPage::Grades)
            ->assertFormFieldExists('section_id', fn (Select $field): bool => array_keys($field->getOptions()) === [$firstClass->section_id])
            ->set('data.term_id', $secondSem->id)
            ->assertFormFieldExists('section_id', fn (Select $field): bool => array_keys($field->getOptions()) === [$secondClass->section_id])
            ->fillForm(['section_id' => $secondClass->section_id, 'class_id' => $secondClass->id])
            ->set('data.school_year_id', $previousYear->id)
            ->assertFormSet(['term_id' => null, 'section_id' => null, 'class_id' => null, 'period' => null])
            ->assertFormFieldIsDisabled('class_id')
            ->assertFormFieldExists('term_id', fn (Select $field): bool => array_keys($field->getOptions()) === [$previousTerm->id])
            ->set('data.term_id', $previousTerm->id)
            ->set('data.section_id', $previousClass->section_id)
            ->assertFormFieldExists('class_id', fn (Select $field): bool => array_keys($field->getOptions()) === [$previousClass->id])
            ->set('data.class_id', $previousClass->id)->assertSee($previousStudent->enrollment->student->full_name)
            ->set('data.class_id', $firstClass->id)->assertDontSee($firstStudent->enrollment->student->full_name)
            ->assertCanNotSeeTableRecords([$firstStudent]);
    }

    public function test_final_grade_sheet_prints_the_assigned_class_with_its_school_year_grades_and_signatories(): void
    {
        $teacher = $this->userWithRole('teacher');
        [$class, $studentSubject] = $this->classAndStudent($teacher, 'FAC301');
        [$otherClass, $otherSubject] = $this->classAndStudent($this->userWithRole('teacher'), 'FAC302');
        app(GradingSetupService::class)->save($this->year, Department::College, [
            'periods' => [
                ['key' => 'prelim', 'label' => 'Preliminary', 'weight' => 1],
                ['key' => 'midterm', 'label' => 'Midterm', 'weight' => 1],
                ['key' => 'final', 'label' => 'Final Exam', 'weight' => 1],
            ],
        ]);
        app(SignatoryService::class)->save(['college' => ['head_title' => 'Dean', 'head_name' => 'Sample Dean', 'registrar_name' => 'Sample Registrar']]);
        foreach (['prelim' => '1.25', 'midterm' => '1.00', 'final' => '1.00'] as $period => $grade) {
            app(GradingService::class)->encode($studentSubject, $period, $grade, $teacher);
        }

        $url = route('faculty.documents.grade-sheet', $class);
        $this->get($url)->assertRedirect(route('filament.faculty.auth.login'));
        $this->actingAs($this->userWithRole('registrar'), 'faculty')->get($url)->assertForbidden();
        $this->actingAs($teacher, 'faculty')->get(route('faculty.documents.grade-sheet', $otherClass))->assertNotFound();
        Filament::setCurrentPanel('faculty');
        $this->page(FacultyPage::FinalGrades)->fillForm(['class_id' => $class->id])->assertSee($url);

        $data = app(FacultyGradeSheet::class)->build($class);
        $this->assertSame([$studentSubject->id], $data['roster']->modelKeys());
        $this->assertNotContains($otherSubject->id, $data['roster']->modelKeys());
        $html = view('faculty::final-grade-sheet', $data)->render();
        foreach (['FAC301', '2026-2027', 'Preliminary', 'Final Exam', '1.25', '1.00', '99-100', '75-77', 'Below 75', 'SAMPLE DEAN', 'SAMPLE REGISTRAR', 'Nothing follows'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue($pdf->headers->hasCacheControlDirective('no-store'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_teacher_can_refer_and_review_their_students_without_access_to_other_classes(): void
    {
        $teacher = $this->userWithRole('teacher');
        [$class, $studentSubject] = $this->classAndStudent($teacher, 'FAC102', moveFromAnotherSection: true);
        [$otherClass, $otherSubject] = $this->classAndStudent($this->userWithRole('teacher'), 'FAC103');
        $secondSem = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        [$secondClass, $secondSubject] = $this->classAndStudent($teacher, 'FAC104', term: $secondSem);
        $this->actingAs($teacher, 'faculty');
        Filament::setCurrentPanel('faculty');

        $this->page(FacultyPage::Transcript)->fillForm(['class_id' => $class->id, 'subject_id' => $studentSubject->id])
            ->assertSee('Unofficial academic record')->assertSee($studentSubject->enrollment->student->full_name)
            ->set('data.subject_id', $otherSubject->id)->assertDontSee($otherSubject->enrollment->student->full_name);
        $this->page(FacultyPage::Checklist)->fillForm(['class_id' => $class->id, 'subject_id' => $studentSubject->id])
            ->assertSee('This student has no assigned curriculum.');
        $this->page(FacultyPage::Syllabus)->set('data.class_id', $otherClass->id)->call('save')->assertForbidden();

        foreach ([FacultyPage::AcademicAchievements, FacultyPage::Fieldwork, FacultyPage::NonAcademicAchievements] as $screen) {
            $this->page($screen)->fillForm(['class_id' => $class->id, 'subject_id' => $studentSubject->id])
                ->fillForm(['title' => $screen->label(), 'details' => 'Student progress record', 'recorded_on' => '2026-12-07'])
                ->call('save')->assertHasNoFormErrors()->assertNotified('Record saved');
        }
        $this->page(FacultyPage::EncodeReferral)->fillForm(['class_id' => $class->id, 'subject_id' => $studentSubject->id])
            ->fillForm(['title' => 'Academic support', 'details' => 'Discuss classroom learning support', 'recorded_on' => '2026-12-07'])
            ->call('save')->assertHasNoFormErrors()->assertNotified('Referral saved');
        $record = FacultyRecord::query()->where('kind', FacultyPage::EncodeReferral)->sole();
        $this->assertSame($studentSubject->enrollment->student_id, $record->student_id);
        $this->page(FacultyPage::EncodeReferral)->set('data.term_id', $secondSem->id)
            ->fillForm(['class_id' => $secondClass->id, 'subject_id' => $secondSubject->id])
            ->fillForm(['title' => 'Study support', 'details' => 'Plan study support for next semester', 'recorded_on' => '2027-01-14'])
            ->call('save')->assertHasNoFormErrors()->assertNotified('Referral saved');
        $secondRecord = FacultyRecord::query()->where('class_schedule_id', $secondClass->id)->sole();
        $this->page(FacultyPage::Referrals)->assertCanSeeTableRecords([$record])->assertCanNotSeeTableRecords([$secondRecord])
            ->set('data.term_id', $secondSem->id)->assertCanSeeTableRecords([$secondRecord])->assertCanNotSeeTableRecords([$record]);
    }

    /** @return array{ClassSchedule, EnrollmentSubject} */
    private function classAndStudent(User $teacher, string $code, bool $moveFromAnotherSection = false, ?Term $term = null): array
    {
        $term ??= $this->firstSem;
        $employee = $teacher->employee()->first() ?? Employee::factory()->create(['user_id' => $teacher->id]);
        $level = $this->level('COL1');
        $sectionAttributes = ['grade_level_id' => $level->id, 'name' => $code, 'capacity' => 40];
        $section = $term->schoolYear->sections()->create($sectionAttributes);
        $homeSection = $moveFromAnotherSection
            ? $term->schoolYear->sections()->create([...$sectionAttributes, 'name' => $code.'-HOME'])
            : $section;
        $subject = Subject::query()->create(['code' => $code, 'name' => 'Faculty test '.$code, 'department' => Department::College, 'units' => 3]);
        $class = ClassSchedule::query()->create([
            'term_id' => $term->id, 'section_id' => $section->id, 'subject_id' => $subject->id,
            'days' => ['M'], 'time_from' => '08:00', 'time_to' => '09:00', 'instructor_id' => $employee->id, 'component' => 'lec',
        ]);
        $enrollment = Enrollment::query()->create([
            'student_id' => Student::factory()->create()->id, 'term_id' => $term->id,
            'grade_level_id' => $level->id, 'status' => EnrollmentStatus::Enrolled,
            'section_id' => $homeSection->id,
        ]);
        $studentSubject = $enrollment->subjects()->create([
            'subject_id' => $subject->id, 'section_id' => $moveFromAnotherSection ? $section->id : null,
        ]);

        return [$class, $studentSubject];
    }

    private function page(FacultyPage $screen): Testable
    {
        return Livewire::withQueryParams(['screen' => $screen->value])->test(FacultyWorkspace::class);
    }
}
