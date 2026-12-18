<?php

namespace Tests\Feature\Students;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Filament\Pages\Admission\AccreditedSchoolsList;
use App\Modules\Students\Filament\Pages\Admission\CoursesCurriculum;
use App\Modules\Students\Filament\Pages\Admission\CoursesFees;
use App\Modules\Students\Filament\Pages\Admission\CoursesOffered;
use App\Modules\Students\Filament\Pages\Admission\CreateOldStudent;
use App\Modules\Students\Filament\Pages\Admission\OldStudentEnrollmentProgress;
use App\Modules\Students\Filament\Pages\Admission\RecruitmentInfo;
use App\Modules\Students\Filament\Pages\Admission\RecruitmentListing;
use App\Modules\Students\Filament\Pages\Admission\SearchStudents;
use App\Modules\Students\Filament\Pages\Admission\TemporaryStudents;
use App\Modules\Students\Filament\Pages\Admission\UploadPicture;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentRecruitment;
use App\Modules\Students\Services\StudentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Admission menu (old system's admission menu): course lists, Student's Info Mgmt and Search dropdowns. */
class AdmissionMenuTest extends RegistrarTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
    }

    public function test_menu_follows_the_old_admission_menu(): void
    {
        $html = $this->get('/admin')->assertOk()->getContent();

        $this->assertSeeInOrderText($html, ['Courses Offered', 'Courses Curriculum', 'Courses Fees', 'Accredited Schools List', 'Registration',
            'Student&#039;s Info Mgmt', 'View/Edit Information', 'Upload/Delete Picture', 'Create Old Student Basic Information',
            'Change Student&#039;s Critical Information', 'Recruitment Info',
            'Search', 'Temporary Students', 'OLD Stud Enrollment Progress', 'Recruitment Listing']);
        $this->assertStringNotContainsString('Admission Schedules', $html);

        foreach ([CoursesOffered::class, CoursesCurriculum::class, CoursesFees::class, AccreditedSchoolsList::class, UploadPicture::class,
            CreateOldStudent::class, RecruitmentInfo::class, SearchStudents::class, TemporaryStudents::class,
            OldStudentEnrollmentProgress::class, RecruitmentListing::class] as $page) {
            $this->get($page::getUrl())->assertOk();
        }
    }

    /** @param  array<int, string>  $texts */
    private function assertSeeInOrderText(string $html, array $texts): void
    {
        $at = 0;
        foreach ($texts as $text) {
            $found = strpos($html, $text, $at);
            $this->assertNotFalse($found, "{$text} not found in order");
            $at = $found + strlen($text);
        }
    }

    public function test_course_lists_and_fees(): void
    {
        $bsit = Program::query()->create(['code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology', 'department' => Department::College, 'is_active' => true]);
        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Tuition, 'name' => 'Tuition', 'basis' => FeeBasis::PerUnit,
            'amount' => 791.03, 'department' => Department::College, 'program_id' => $bsit->id]);
        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Miscellaneous, 'name' => 'Library', 'basis' => FeeBasis::Fixed,
            'amount' => 500, 'department' => Department::College]);

        Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::OtherCharge, 'name' => 'Computer lab', 'basis' => FeeBasis::PerSubject,
            'amount' => 2150, 'department' => Department::College, 'subject_id' => Subject::query()->firstOrCreate(['code' => 'ITCC 001'], ['name' => 'Introduction to Computing', 'department' => Department::College, 'units' => 3])->id]);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['GECC 001', 'ITCC 001'], $bsit);
        $gecc = Subject::query()->where('code', 'GECC 001')->sole();

        Livewire::test(CoursesOffered::class)->assertCanSeeTableRecords([$bsit]);

        // Course Fee: the semester's curriculum subjects with their fees; unticking one leaves it out of the total.
        $page = Livewire::test(CoursesFees::class)
            ->fillForm(['course' => $bsit->name])
            ->assertSet('data.program_id', $bsit->id)
            ->assertSet('data.curriculum_id', $curriculum->id)
            ->fillForm(['grade_level_id' => $this->level('COL1')->id, 'school_year_id' => $this->year->id, 'term_id' => $this->firstSem->id])
            ->call('proceed')
            ->assertHasNoFormErrors()
            ->assertSee('Estimated Assessment For 1st Semester, 2026 - 2027')
            ->assertSee('GECC 001')
            ->assertSee('2,373.09')
            ->assertSee('4,523.09')
            ->assertSee('7,396.18');
        $page->call('toggleSubject', $gecc->id)->assertSee('5,023.09')->assertDontSee('7,396.18');

        // Courses Curriculum: course, then curriculum year (latest preselected); Proceed shows the curriculum with lab fees.
        Livewire::test(CoursesCurriculum::class)
            ->fillForm(['course' => $bsit->name])
            ->assertSet('data.curriculum_id', $curriculum->id)
            ->call('proceed')
            ->assertHasNoFormErrors()
            ->assertSet('shownCurriculumId', $curriculum->id)
            ->assertSee('First Semester')
            ->assertSee('ITCC 001')
            ->assertSee('2,150.00');
    }

    public function test_old_student_recruitment_and_search(): void
    {
        // Old student manual registration: Student ID first (a used one is refused), then the old record.
        $bsit = Program::query()->create(['code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology', 'department' => Department::College, 'is_active' => true]);
        $taken = Student::factory()->create();
        Livewire::test(CreateOldStudent::class)
            ->assertSee('Basic Education')
            ->assertSee('Higher Education')
            ->call('chooseEducation', 'higher')
            ->fillForm(['student_no' => $taken->student_no])
            ->call('proceed')
            ->assertHasFormErrors(['student_no'])
            ->assertSet('studentNo', null)
            ->fillForm(['student_no' => '2015-00123'])
            ->call('proceed')
            ->assertHasNoFormErrors()
            ->assertSet('studentNo', '2015-00123')
            ->fillForm(['course' => $bsit->name])
            ->assertSet('data.program_id', $bsit->id)
            ->fillForm(['grade_level_id' => $this->level('COL1')->id, 'term_type' => TermType::FirstSemester->value, 'year_from' => 2015, 'year_to' => 2016,
                'entry_status' => EntryStatus::New->value, 'sex' => Sex::Female->value, 'last_name' => 'Cruz', 'first_name' => 'Ana'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertSet('studentNo', null);
        // Basic Education: year level only (no course / term below Senior High), full year.
        Livewire::test(CreateOldStudent::class)
            ->call('chooseEducation', 'basic')
            ->fillForm(['student_no' => 'G-2012-001'])
            ->call('proceed')
            ->fillForm(['grade_level_id' => $this->level('G7')->id, 'year_from' => 2012, 'year_to' => 2013,
                'entry_status' => EntryStatus::New->value, 'sex' => Sex::Male->value, 'last_name' => 'Santos', 'first_name' => 'Ben'])
            ->call('save')
            ->assertHasNoFormErrors();
        $basic = Student::query()->where('student_no', 'G-2012-001')->sole();
        $this->assertNull($basic->program_id);
        $this->assertSame($this->level('G7')->id, $basic->grade_level_id);
        $this->assertStringContainsString('S.Y. 2012-2013, Full year', $basic->entry_remarks);

        $old = Student::query()->where('student_no', '2015-00123')->sole();
        $this->assertSame($bsit->id, $old->program_id);
        $this->assertStringContainsString('S.Y. 2015-2016, 1st Semester', $old->entry_remarks);

        Livewire::withQueryParams(['student' => $old->id])->test(RecruitmentInfo::class)
            ->fillForm(['source' => 'referral', 'recruiter_type' => 'faculty', 'recruited_by' => 'Ms. Reyes', 'recruited_on' => today()->toDateString()])
            ->call('save')
            ->assertNotified('Recruitment info saved');
        $this->assertSame('Ms. Reyes', StudentRecruitment::query()->where('student_id', $old->id)->value('recruited_by'));
        Livewire::test(RecruitmentListing::class)->assertSee('Ms. Reyes')->assertSee('Referral');

        // Registered on Registration: a temporary student until enrolled. Old students keep their old ID (not temporary).
        $registered = app(StudentService::class)->register(['last_name' => 'Cruz', 'first_name' => 'Lia', 'birthdate' => '2010-03-04', 'sex' => 'female']);
        Livewire::test(TemporaryStudents::class)->assertCanSeeTableRecords([$registered])->assertCanNotSeeTableRecords([$old]);
        $enrolled = Student::factory()->create();
        app(EnrollmentService::class)->enroll($enrolled, $this->fullYear, $this->level('G7'));
        Livewire::test(TemporaryStudents::class)->assertCanNotSeeTableRecords([$enrolled]);
        Livewire::test(SearchStudents::class)->searchTable('Cruz')->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$enrolled]);
    }

    public function test_old_student_enrollment_progress(): void
    {
        // Both enrolled last term (full year); one is back this semester.
        $service = app(EnrollmentService::class);
        $waiting = Student::factory()->create();
        $back = Student::factory()->create();
        foreach ([$waiting, $back] as $student) {
            $service->enroll($student, $this->fullYear, $this->level('G7'));
        }
        Enrollment::query()->create(['student_id' => $back->id, 'term_id' => $this->firstSem->id, 'grade_level_id' => $this->level('G7')->id,
            'status' => EnrollmentStatus::Enrolled, 'enrolled_at' => now()]);

        Livewire::test(OldStudentEnrollmentProgress::class)
            ->fillForm(['term_id' => $this->firstSem->id])
            ->assertCanSeeTableRecords([$waiting, $back])
            ->filterTable('progress', 'not_enrolled')
            ->assertCanSeeTableRecords([$waiting])
            ->assertCanNotSeeTableRecords([$back]);
    }

    public function test_upload_and_delete_picture(): void
    {
        Storage::fake('public');
        $student = Student::factory()->create();
        Storage::disk('public')->put('student-photos/old.jpg', 'x');
        $student->update(['photo_path' => 'student-photos/old.jpg']);

        Livewire::withQueryParams(['student' => $student->id])->test(UploadPicture::class)
            ->assertSet('data.student_id', $student->id)
            ->call('deletePicture')
            ->assertNotified('Picture deleted');
        $this->assertNull($student->fresh()->photo_path);
        Storage::disk('public')->assertMissing('student-photos/old.jpg');

        Livewire::withQueryParams(['student' => $student->id])->test(UploadPicture::class)
            ->fillForm(['photo' => UploadedFile::fake()->image('id.jpg')])
            ->call('save')
            ->assertNotified('Picture saved');
        $this->assertNotNull($path = $student->fresh()->photo_path);
        Storage::disk('public')->assertExists($path);
    }
}
