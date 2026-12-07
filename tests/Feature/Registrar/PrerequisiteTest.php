<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\ViewCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\EditCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\RelationManagers\CurriculumSubjectsRelationManager as BuilderRelationManager;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Modules\Registrar\Filament\Resources\Enrollments\RelationManagers\SubjectsRelationManager;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\CurriculumService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class PrerequisiteTest extends RegistrarTestCase
{
    protected Curriculum $bsed;

    protected Term $secondSem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secondSem = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        $program = $this->program('BSEd', Department::College);
        $col1 = $this->level('COL1');

        // 1st sem: EDUC101, PE1. 2nd sem: EDUC102 (needs EDUC101), PE2 (needs PE1), GE2 (none).
        $this->bsed = $this->curriculum($col1, TermType::FirstSemester, ['EDUC101', 'PE1'], $program);
        $this->curriculum($col1, TermType::SecondSemester, ['EDUC102', 'PE2', 'GE2'], $program, $this->bsed);
        $this->addPrerequisite('EDUC102', 'EDUC101');
        $this->addPrerequisite('PE2', 'PE1');
    }

    private function addPrerequisite(string $code, string $prereq): void
    {
        $this->row($code)->prerequisites()->attach($this->subject($prereq)->id);
    }

    private function row(string $code): CurriculumSubject
    {
        return $this->bsed->subjects()->where('subject_id', $this->subject($code)->id)->firstOrFail();
    }

    private function subject(string $code): Subject
    {
        return Subject::query()->where('code', $code)->firstOrFail();
    }

    /** Enroll in 1st sem and finish with the given final grades (college scale). */
    private function firstSemWith(Student $student, array $grades): Enrollment
    {
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $this->bsed->program);
        foreach ($enrollment->subjects()->with('subject')->get() as $es) {
            foreach (['prelim', 'midterm', 'final'] as $p) {
                app(GradingService::class)->encode($es->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $p, $this->collegePercent($grades[$es->subject->code]));
            }
        }

        return $enrollment;
    }

    private function codes(Enrollment $enrollment): array
    {
        return $enrollment->subjects()->with('subject')->get()->pluck('subject.code')->sort()->values()->all();
    }

    public function test_subjects_with_unpassed_prerequisites_are_left_out_and_reported(): void
    {
        $student = Student::factory()->create();
        $this->firstSemWith($student, ['EDUC101' => 2.00, 'PE1' => 5.00]); // PE1 failed

        $service = app(EnrollmentService::class);
        $second = $service->enroll($student, $this->secondSem, $this->level('COL1'), $this->bsed->program);

        $this->assertSame(['EDUC102', 'GE2'], $this->codes($second));
        $this->assertSame(['PE2' => 'PE1'], $service->skippedSubjects());
    }

    public function test_in_progress_or_incomplete_prerequisites_do_not_count(): void
    {
        $student = Student::factory()->create();
        $first = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $this->bsed->program);
        app(GradingService::class)->markIncomplete($first->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'PE1'))->first());

        $service = app(EnrollmentService::class);
        $second = $service->enroll($student, $this->secondSem, $this->level('COL1'), $this->bsed->program);

        $this->assertSame(['GE2'], $this->codes($second));
        $this->assertSame(['EDUC102' => 'EDUC101', 'PE2' => 'PE1'], $service->skippedSubjects());
    }

    public function test_adding_a_subject_with_unmet_prerequisite_needs_an_override_reason(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $student = Student::factory()->create();
        $this->firstSemWith($student, ['EDUC101' => 2.00, 'PE1' => 5.00]);
        $second = app(EnrollmentService::class)->enroll($student, $this->secondSem, $this->level('COL1'), $this->bsed->program);

        try {
            app(EnrollmentService::class)->addSubject($second, $this->subject('PE2'));
            $this->fail('Override reason required');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('PE1', $e->errors()['prerequisite_override'][0]);
        }

        // The enrollment's Add subject button opens Registrar → Add subjects (maximum units, conflicts, prerequisites).
        Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $second, 'pageClass' => ViewEnrollment::class])
            ->assertTableActionHasUrl('addSubject', \App\Modules\Registrar\Filament\Pages\AddSubjects::getUrl(['enrollment' => $second->id]));

        app(EnrollmentService::class)->addSubject($second, $this->subject('PE2'), 'Credited from previous school');

        $pe2 = $second->subjects()->where('subject_id', $this->subject('PE2')->id)->sole();
        $this->assertSame('Credited from previous school', $pe2->prerequisite_override);
        $this->assertTrue(Audit::query()->where('auditable_type', $pe2::class)->where('auditable_id', $pe2->id)->exists());
    }

    public function test_enroll_form_warns_about_left_out_subjects(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $student = Student::factory()->create(['curriculum_id' => $this->bsed->id]);

        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->secondSem->id, 'grade_level_id' => $this->level('COL1')->id])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Student enrolled; some subjects were left out');
    }

    public function test_prospectus_offers_only_earlier_subjects_as_prerequisites_and_saves_them(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $col2 = $this->level('COL2');
        $educ201 = Subject::query()->create(['code' => 'EDUC201', 'name' => 'Facilitating Learning', 'department' => Department::College, 'units' => 3]);

        $rm = Livewire::test(BuilderRelationManager::class, ['ownerRecord' => $this->bsed, 'pageClass' => EditCurriculum::class]);

        $rm->callTableAction('create', data: [
            'grade_level_id' => $col2->id, 'term_type' => 'first_semester', 'subject_id' => $educ201->id,
            'prerequisites' => [$this->subject('EDUC102')->id, $this->subject('EDUC101')->id],
        ])->assertHasNoTableActionErrors();

        $row = $this->bsed->subjects()->where('subject_id', $educ201->id)->sole();
        $this->assertEqualsCanonicalizing(['EDUC101', 'EDUC102'], $row->prerequisites->pluck('code')->all());

        // A same-term subject is not a valid prerequisite.
        $rm->callTableAction('create', data: [
            'grade_level_id' => $this->level('COL1')->id, 'term_type' => 'first_semester',
            'subject_id' => Subject::query()->create(['code' => 'X1', 'name' => 'X', 'department' => Department::College])->id,
            'prerequisites' => [$this->subject('PE1')->id],
        ])->assertHasTableActionErrors(['prerequisites']);
    }

    public function test_duplicate_copies_prerequisites_and_removing_a_subject_clears_it_as_prerequisite(): void
    {
        $copy = app(CurriculumService::class)->duplicate($this->bsed, ['code' => 'BSED-NEW', 'name' => 'BSEd new']);

        $copiedRow = $copy->subjects()->where('subject_id', $this->subject('EDUC102')->id)->sole();
        $this->assertSame(['EDUC101'], $copiedRow->prerequisites->pluck('code')->all());

        $copy->subjects()->where('subject_id', $this->subject('EDUC101')->id)->sole()->delete();
        $this->assertCount(0, $copiedRow->fresh()->prerequisites);
        $this->assertCount(1, $this->row('EDUC102')->prerequisites, 'Original curriculum untouched');
    }
}
