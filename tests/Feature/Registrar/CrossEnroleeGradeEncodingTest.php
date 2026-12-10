<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\CrossEnroleeGradeEncoding;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Registrar > Cross-Enrolee Grade Encoding: subjects taken at another school, credited to curriculum subjects. */
class CrossEnroleeGradeEncodingTest extends RegistrarTestCase
{
    private Curriculum $curriculum;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101', 'IT102'], $this->program('BSIT', Department::College));
        $this->student = Student::factory()->create(['first_name' => 'Juan', 'middle_name' => 'Santos', 'last_name' => 'Cruz', 'suffix' => null,
            'curriculum_id' => $this->curriculum->id, 'program_id' => $this->curriculum->program_id]);
    }

    public function test_encodes_a_subject_taken_at_another_school(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $it101 = Subject::query()->where('code', 'IT101')->value('id');

        Livewire::withQueryParams(['student' => $this->student->id])->test(CrossEnroleeGradeEncoding::class)
            ->assertSeeInOrder(['Student Name', 'JUAN SANTOS CRUZ', 'Course/Major (curriculum year)', 'BSIT', '(2018 - 2019)',
                'School where subject is enrolled', 'School year from', 'Term', 'Year Level',
                'Internship / clerkship / cadetship subject', 'Subject code', 'Credit earned', 'Final grade', 'Remarks',
                'Enter if the subject code and title are different from the subject in the curriculum', 'Add',
                'Cross-enrolled subjects of the student', 'No cross-enrolled subjects yet'])
            ->fillForm(['school' => 'Ateneo de Davao University', 'year_from' => 2015, 'year_to' => 2016, 'semester' => 'first_semester',
                'grade_level_id' => $this->level('COL1')->id, 'subject_id' => $it101], 'entryForm')
            ->assertSet('entry.credit_earned', 3.0)
            ->fillForm(['credit_earned' => 2.5, 'final_grade' => 1.75, 'taken_code' => 'gecc 001', 'taken_title' => 'Understanding the Self'], 'entryForm')
            ->call('add')
            ->assertNotified('Subject added')
            ->assertSet('entry.school', 'Ateneo de Davao University')
            ->assertSet('entry.subject_id', null)
            ->assertSee(['Ateneo de Davao University', 'Taken as GECC 001', 'Understanding the Self']);

        $line = EnrollmentSubject::query()->with('enrollment.term.schoolYear')->sole();
        $this->assertTrue($line->enrollment->is_old_record);
        $this->assertSame('2015-2016', $line->enrollment->term->schoolYear->name);
        $this->assertSame(SubjectRemark::Passed, $line->remark);
        $this->assertSame('GECC 001', $line->taken_code);

        // The checklist counts it, with the units credited.
        $row = collect(app(ChecklistService::class)->build($this->student->fresh())['terms'])->flatMap(fn ($t) => $t['rows'])->firstWhere('code', 'IT101');
        $this->assertSame(2.5, (float) $row['credit_earned']);

        // A remark without a grade; the same subject in the same term is updated.
        Livewire::withQueryParams(['student' => $this->student->id])->test(CrossEnroleeGradeEncoding::class)
            ->fillForm(['school' => 'Ateneo de Davao University', 'year_from' => 2015, 'year_to' => 2016, 'semester' => 'first_semester',
                'grade_level_id' => $this->level('COL1')->id, 'subject_id' => $it101, 'final_grade' => null, 'remark' => 'incomplete'], 'entryForm')
            ->call('add')
            ->assertNotified('Subject added');
        $this->assertSame(SubjectRemark::Incomplete, EnrollmentSubject::query()->sole()->remark);

        Livewire::withQueryParams(['student' => $this->student->id])->test(CrossEnroleeGradeEncoding::class)
            ->callAction(TestAction::make('remove')->table(EnrollmentSubject::query()->sole()));
        $this->assertDatabaseCount('enrollment_subjects', 0);
    }

    public function test_refuses_bad_entries_and_terms_taken_in_this_system(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $it102 = Subject::query()->where('code', 'IT102')->value('id');
        $entry = ['school' => 'Ateneo de Davao University', 'year_from' => 2015, 'year_to' => 2016, 'semester' => 'first_semester',
            'grade_level_id' => $this->level('COL1')->id, 'subject_id' => $it102];

        Livewire::withQueryParams(['student' => $this->student->id])->test(CrossEnroleeGradeEncoding::class)
            ->fillForm($entry, 'entryForm')->call('add')
            ->assertNotified('Subject not added');
        Livewire::withQueryParams(['student' => $this->student->id])->test(CrossEnroleeGradeEncoding::class)
            ->fillForm([...$entry, 'final_grade' => 1.33], 'entryForm')->call('add')
            ->assertNotified('Subject not added');

        app(EnrollmentService::class)->enroll($this->student, $this->firstSem, $this->level('COL1'), $this->program('BSIT', Department::College));
        Livewire::withQueryParams(['student' => $this->student->id])->test(CrossEnroleeGradeEncoding::class)
            ->fillForm([...$entry, 'year_from' => 2026, 'year_to' => 2027, 'final_grade' => 2.0], 'entryForm')->call('add')
            ->assertNotified('Subject not added');
        $this->assertDatabaseMissing('enrollment_subjects', ['taken_at' => 'Ateneo de Davao University']);
    }
}
