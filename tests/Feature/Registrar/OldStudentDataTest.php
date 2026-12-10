<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\OldStudentData\OldStudentDataManagement;
use App\Modules\Registrar\Filament\Pages\OldStudentData\OldStudentGradeEncoding;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\TranscriptService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Registrar > Old Student Data Mgmt: grades of terms taken before this system. */
class OldStudentDataTest extends RegistrarTestCase
{
    private Curriculum $curriculum;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101', 'IT102'], $this->program('BSIT', Department::College));
        $this->student = Student::factory()->create(['last_name' => 'OLDIE', 'curriculum_id' => $this->curriculum->id, 'program_id' => $this->curriculum->program_id]);
    }

    public function test_main_page_lists_the_three_grade_encoding_operations(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(OldStudentDataManagement::class)
            ->assertSeeInOrder(['Operation:', 'Grade Encoding (Old Student - With Curriculum)', 'Grade Encoding (Subjects From Other Course)',
                'Grade Encoding (Old Student - Curriculum Not Created)'])
            ->assertSeeHtml(e(OldStudentGradeEncoding::getUrl(['mode' => 'no-curriculum'])));

        $this->actingAs($this->userWithRole('teacher'));
        $this->assertFalse(OldStudentDataManagement::canAccess());
    }

    public function test_with_curriculum_lists_the_curriculum_subjects_and_saves_an_old_term(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        $page = Livewire::withQueryParams(['mode' => 'curriculum'])->test(OldStudentGradeEncoding::class)
            ->fillForm(['student_id' => $this->student->id, 'school_year' => '2015-2016', 'semester' => TermType::FirstSemester->value, 'grade_level_id' => $this->level('COL1')->id], 'form');
        $rows = $page->get('data.rows');
        $this->assertSame(['IT101 - IT101', 'IT102 - IT102'], array_values(array_column($rows, 'subject')));
        [$first, $second] = array_keys($rows);

        $page->set("data.rows.{$first}.grade", '1.50')->set("data.rows.{$second}.remark", 'incomplete')
            ->call('save')
            ->assertNotified('2 grade(s) saved');

        $year = SchoolYear::query()->where('name', '2015-2016')->sole();
        $enrollment = Enrollment::query()->where('student_id', $this->student->id)->sole();
        $this->assertSame([true, EnrollmentStatus::Completed, $year->id, $this->curriculum->id],
            [$enrollment->is_old_record, $enrollment->status, $enrollment->term->school_year_id, $enrollment->curriculum_id]);
        $lines = $enrollment->subjects()->with('subject')->get()->keyBy('subject.code');
        $this->assertSame([1.5, SubjectRemark::Passed], [(float) $lines['IT101']->final_grade, $lines['IT101']->remark]);
        $this->assertSame([null, SubjectRemark::Incomplete], [$lines['IT102']->final_grade, $lines['IT102']->remark]);

        // The checklist and the transcript count them.
        $checklist = collect(app(ChecklistService::class)->build($this->student->fresh())['terms'])->flatMap(fn ($t) => $t['rows'])->keyBy('code');
        $this->assertSame('Passed', $checklist['IT101']['status']);
        $this->assertSame('2015-2016 1st Semester', app(TranscriptService::class)->build($this->student->fresh())['terms'][0]['term']);

        // Shown below, where a wrong grade is removed; the term goes when its last subject does.
        $page->assertCanSeeTableRecords($enrollment->subjects);
        foreach ($enrollment->subjects as $line) {
            $page->callAction(TestAction::make('remove')->table($line));
        }
        $this->assertSame(0, EnrollmentSubject::query()->count());
        $this->assertSoftDeleted($enrollment);
    }

    public function test_subjects_from_other_course_and_without_curriculum(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $other = Subject::query()->create(['code' => 'ACCT1', 'name' => 'Basic Accounting', 'department' => Department::College, 'units' => 3]);
        $bsba = $this->program('BSBA', Department::College);

        Livewire::withQueryParams(['mode' => 'other-course'])->test(OldStudentGradeEncoding::class)
            ->fillForm([
                'student_id' => $this->student->id, 'school_year' => '2014-2015', 'semester' => TermType::SecondSemester->value,
                'grade_level_id' => $this->level('COL1')->id, 'program_id' => $bsba->id,
                'rows' => [['subject_id' => $other->id, 'grade' => '5.00', 'remark' => null]],
            ], 'form')
            ->call('save')
            ->assertNotified('1 grade(s) saved');
        $line = EnrollmentSubject::query()->where('subject_id', $other->id)->sole();
        $this->assertSame([SubjectRemark::Failed, $bsba->id], [$line->remark, $line->enrollment->program_id]);

        // Curriculum not created: typed subjects are added to Subject Maintenance as inactive.
        Livewire::withQueryParams(['mode' => 'no-curriculum'])->test(OldStudentGradeEncoding::class)
            ->fillForm([
                'student_id' => $this->student->id, 'school_year' => '2013-2014', 'semester' => TermType::FirstSemester->value,
                'grade_level_id' => $this->level('COL1')->id,
                'rows' => [['code' => 'old 101', 'name' => 'Old Programming', 'units' => 3, 'grade' => '1.75', 'remark' => null]],
            ], 'form')
            ->call('save')
            ->assertNotified('1 grade(s) saved');
        $subject = Subject::query()->where('code', 'OLD 101')->sole();
        $this->assertSame([false, 3.0], [$subject->is_active, (float) $subject->units]);
        $this->assertSame(['2013-2014 1st Semester', '2014-2015 2nd Semester'],
            app(TranscriptService::class)->build($this->student->fresh())['terms']->pluck('term')->all());
    }

    public function test_wrong_grades_and_terms_already_in_the_system_are_refused(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $it101 = Subject::query()->where('code', 'IT101')->sole();
        $form = fn (string $year, string $grade) => [
            'student_id' => $this->student->id, 'school_year' => $year, 'semester' => TermType::FirstSemester->value,
            'grade_level_id' => $this->level('COL1')->id, 'program_id' => $this->curriculum->program_id,
            'rows' => [['subject_id' => $it101->id, 'grade' => $grade, 'remark' => null]],
        ];

        Livewire::withQueryParams(['mode' => 'other-course'])->test(OldStudentGradeEncoding::class)
            ->fillForm($form('2015-2016', '2.10'), 'form')->call('save')->assertNotified('Grades not saved');

        app(EnrollmentService::class)->enroll($this->student, $this->firstSem, $this->level('COL1'), $this->curriculum->program);
        Livewire::withQueryParams(['mode' => 'other-course'])->test(OldStudentGradeEncoding::class)
            ->fillForm($form('2026-2027', '1.00'), 'form')->call('save')->assertNotified('Grades not saved');

        $this->assertSame(0, Enrollment::query()->where('is_old_record', true)->count());
    }
}
