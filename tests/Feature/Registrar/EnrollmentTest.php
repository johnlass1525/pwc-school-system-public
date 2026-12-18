<?php

namespace Tests\Feature\Registrar;

use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class EnrollmentTest extends RegistrarTestCase
{
    private function service(): EnrollmentService
    {
        return app(EnrollmentService::class);
    }

    public function test_basic_ed_enrollment_loads_full_year_curriculum(): void
    {
        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, ['ENG7', 'MATH7', 'SCI7']);
        $section = $this->section($g7, 'Rizal');

        $enrollment = $this->service()->enroll(Student::factory()->create(), $this->fullYear, $g7, null, $section);

        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);
        $this->assertSame(['ENG7', 'MATH7', 'SCI7'], $enrollment->subjects()->with('subject')->get()->pluck('subject.code')->all());
    }

    public function test_senior_high_enrolls_for_the_full_year_with_both_semesters_of_its_strand(): void
    {
        $g11 = $this->level('G11');
        $stem = $this->program('STEM', Department::SeniorHigh);
        $abm = $this->program('ABM', Department::SeniorHigh);
        $this->curriculum($g11, TermType::FirstSemester, ['ORALCOM', 'GENMATH', 'PRECAL'], $stem);
        $this->curriculum($g11, TermType::SecondSemester, ['STATS'], $stem);             // other semester
        $this->curriculum($g11, TermType::FirstSemester, ['ORALCOM', 'BUSMATH'], $abm);  // other strand

        $student = Student::factory()->create();
        // Senior High enrolls for the full year (user decision 2026-12-03), not per semester.
        $this->expectValidationError('term_id', fn () => $this->service()->enroll(Student::factory()->create(), $this->firstSem, $g11, $stem));
        $enrollment = $this->service()->enroll($student, $this->fullYear, $g11, $stem);

        $codes = $enrollment->subjects()->with('subject')->get()->pluck('subject.code')->sort()->values()->all();
        $this->assertSame(['GENMATH', 'ORALCOM', 'PRECAL', 'STATS'], $codes);

        // First enrollment assigns the strand and its curriculum to the student.
        $student->refresh();
        $this->assertSame($stem->id, $student->program_id);
        $this->assertSame('STEM-TEST', $student->curriculum->code);
        $this->assertSame($student->curriculum_id, $enrollment->curriculum_id);
    }

    public function test_term_must_match_department(): void
    {
        $this->expectValidationError('term_id', fn () => $this->service()
            ->enroll(Student::factory()->create(), $this->firstSem, $this->level('G3')));

        $this->expectValidationError('term_id', fn () => $this->service()
            ->enroll(Student::factory()->create(), $this->fullYear, $this->level('COL1'), $this->program('BSEd', Department::College)));
    }

    public function test_college_requires_a_college_program(): void
    {
        $this->expectValidationError('program_id', fn () => $this->service()
            ->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1')));

        $this->expectValidationError('program_id', fn () => $this->service()
            ->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $this->program('STEM', Department::SeniorHigh)));
    }

    public function test_student_cannot_be_enrolled_twice_in_the_same_term(): void
    {
        $student = Student::factory()->create();
        $this->service()->enroll($student, $this->fullYear, $this->level('G1'));

        $this->expectValidationError('student_id', fn () => $this->service()->enroll($student, $this->fullYear, $this->level('G2')));
    }

    public function test_only_active_students_can_enroll(): void
    {
        $student = Student::factory()->create(['status' => StudentStatus::Graduated]);

        $this->expectValidationError('student_id', fn () => $this->service()->enroll($student, $this->fullYear, $this->level('G1')));
    }

    public function test_full_section_is_rejected(): void
    {
        $k = $this->level('K');
        $section = $this->section($k, 'Sampaguita', capacity: 1);
        $this->service()->enroll(Student::factory()->create(), $this->fullYear, $k, null, $section);

        $this->expectValidationError('section_id', fn () => $this->service()
            ->enroll(Student::factory()->create(), $this->fullYear, $k, null, $section));
    }

    public function test_dropping_a_subject_keeps_it_with_drp_remark(): void
    {
        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, ['ENG7', 'MATH7']);
        $enrollment = $this->service()->enroll(Student::factory()->create(), $this->fullYear, $g7);

        $this->service()->dropSubject($enrollment, Subject::query()->where('code', 'MATH7')->firstOrFail());

        $this->assertCount(2, $enrollment->subjects);
        $this->assertSame(SubjectRemark::Dropped, $enrollment->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'MATH7'))->first()->remark);
    }

    public function test_registrar_enrolls_from_the_form_and_sees_rule_errors_on_fields(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $g8 = $this->level('G8');
        $this->curriculum($g8, TermType::FullYear, ['ENG8']);
        $student = Student::factory()->create();

        // A semester with Grade 8 moves to the Full year on its own; a semester picked afterwards is refused.
        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->firstSem->id, 'grade_level_id' => $g8->id])
            ->assertSet('data.term_id', $this->fullYear->id)
            ->set('data.term_id', $this->firstSem->id)
            ->call('create')
            ->assertHasFormErrors(['term_id']);

        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->fullYear->id, 'grade_level_id' => $g8->id])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(Assessment::getUrl(['enrollment' => Enrollment::query()->sole()->id]));

        $enrollment = Enrollment::query()->sole();
        $this->assertTrue($enrollment->student->is($student));
        $this->assertCount(1, $enrollment->subjects);

        // The Assessment page opens on that enrollment, ready to save.
        $this->get(Assessment::getUrl(['enrollment' => $enrollment->id]))->assertOk()
            ->assertSee($student->student_no)->assertSee('Save assessment');

        // Staff who can't save assessments go to the enrollment, as before.
        $this->actingAs($this->teacherWithPages('registrar.enrollments'));
        auth()->user()->givePermissionTo('registrar.enroll');
        $other = Student::factory()->create();
        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $other->id, 'term_id' => $this->fullYear->id, 'grade_level_id' => $g8->id])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(EnrollmentResource::getUrl('view', ['record' => Enrollment::query()->where('student_id', $other->id)->sole()]));
    }

    public function test_enrollment_pages_open_and_teacher_cannot_enroll(): void
    {
        $enrollment = $this->service()->enroll(Student::factory()->create(), $this->fullYear, $this->level('G1'));

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(EnrollmentResource::getUrl('index'))->assertOk();
        $this->get(EnrollmentResource::getUrl('view', ['record' => $enrollment]))->assertOk()->assertSee($enrollment->student->student_no);

        $this->actingAs($this->teacherWithPages('registrar.enrollments'));
        $this->get(EnrollmentResource::getUrl('index'))->assertOk();
        $this->get(EnrollmentResource::getUrl('create'))->assertForbidden();
    }

    public function test_student_list_filters_by_current_grade_level(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $g5 = Student::factory()->create();
        $g6 = Student::factory()->create();
        $this->service()->enroll($g5, $this->fullYear, $this->level('G5'));
        $this->service()->enroll($g6, $this->fullYear, $this->level('G6'));

        Livewire::test(ListStudents::class)
            ->filterTable('grade_level', $this->level('G5')->id)
            ->assertCanSeeTableRecords([$g5])
            ->assertCanNotSeeTableRecords([$g6]);
    }

    private function expectValidationError(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected a validation error on [{$field}].");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }
}
