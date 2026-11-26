<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\ViewCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\EditCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\RelationManagers\CurriculumSubjectsRelationManager as BuilderRelationManager;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Filament\Resources\GradeLevels\GradeLevelResource;
use App\Modules\Registrar\Filament\Resources\GradeLevels\Pages\EditGradeLevel;
use App\Modules\Registrar\Filament\Resources\GradeLevels\RelationManagers\CurriculumSubjectsRelationManager;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class CurriculumTest extends RegistrarTestCase
{
    /** BSEd with an old (2018) and a new (2025) curriculum that differ in 1st year 1st sem. */
    private function bsedVersions(): array
    {
        $bsed = $this->program('BSEd', Department::College);
        $col1 = $this->level('COL1');

        $old = Curriculum::query()->create(['program_id' => $bsed->id, 'code' => 'BSED-2018', 'name' => 'BSEd 2018', 'effective_school_year' => '2018-2019', 'reference' => 'CMO No. 75 s. 2017']);
        $new = Curriculum::query()->create(['program_id' => $bsed->id, 'code' => 'BSED-2025', 'name' => 'BSEd 2025', 'effective_school_year' => '2025-2026']);

        $this->curriculum($col1, TermType::FirstSemester, ['GE1', 'EDUC101'], $bsed, $old);
        $this->curriculum($col1, TermType::FirstSemester, ['GE1', 'EDUC110', 'AI101'], $bsed, $new);
        $this->curriculum($col1, TermType::SecondSemester, ['GE2'], $bsed, $new);

        return [$bsed, $old, $new];
    }

    private function codes(Enrollment $enrollment): array
    {
        return $enrollment->subjects()->with('subject')->get()->pluck('subject.code')->sort()->values()->all();
    }

    public function test_students_keep_their_own_curriculum_and_new_students_get_the_newest(): void
    {
        [$bsed, $old, $new] = $this->bsedVersions();
        $col1 = $this->level('COL1');

        $returning = Student::factory()->create(['curriculum_id' => $old->id]);
        $freshman = Student::factory()->create();

        $this->assertSame($bsed->id, $returning->program_id, 'Program follows the curriculum');

        $a = app(EnrollmentService::class)->enroll($returning, $this->firstSem, $col1, $bsed);
        $b = app(EnrollmentService::class)->enroll($freshman, $this->firstSem, $col1, $bsed);

        $this->assertSame(['EDUC101', 'GE1'], $this->codes($a));
        $this->assertSame($old->id, $a->curriculum_id);
        $this->assertSame(['AI101', 'EDUC110', 'GE1'], $this->codes($b));
        $this->assertSame($new->id, $freshman->fresh()->curriculum_id);
    }

    public function test_closed_curriculum_is_not_given_to_new_students(): void
    {
        [$bsed, $old, $new] = $this->bsedVersions();
        $new->update(['is_active' => false]);

        $this->assertTrue(Curriculum::latestFor($bsed)->is($old));
    }

    public function test_program_without_curriculum_or_wrong_curriculum_is_rejected(): void
    {
        [$bsed, $old] = $this->bsedVersions();
        $bsba = $this->program('BSBA', Department::College);

        try {
            app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $bsba);
            $this->fail('Program without curriculum must be rejected');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('curriculum_id', $e->errors());
        }

        $other = Curriculum::query()->create(['program_id' => $bsba->id, 'code' => 'BSBA-2018', 'name' => 'BSBA 2018']);
        $this->expectException(ValidationException::class);
        app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $bsed, null, $other);
    }

    public function test_shifting_course_updates_the_students_program_and_curriculum(): void
    {
        [$bsed, $old] = $this->bsedVersions();
        $bsba = $this->program('BSBA', Department::College);
        $bsbaCurriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['MGT101'], $bsba);
        $student = Student::factory()->create(['curriculum_id' => $old->id]);

        app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsba);

        $student->refresh();
        $this->assertSame($bsba->id, $student->program_id);
        $this->assertTrue($student->curriculum->is($bsbaCurriculum));
    }

    public function test_duplicating_a_curriculum_copies_its_subjects(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        [, $old] = $this->bsedVersions();

        Livewire::test(ViewCurriculum::class, ['record' => $old->getRouteKey()])
            ->callAction('duplicate', data: ['year_from' => 2026, 'year_to' => 2027, 'reference' => 'CMO 2026', 'close_old' => true])
            ->assertHasNoActionErrors();

        $copy = Curriculum::query()->where('code', 'BSED-2026')->sole();
        $this->assertSame('BSEd Curriculum 2026-2027', $copy->name);
        $this->assertSame('2026-2027', $copy->effective_school_year);
        $this->assertSame($old->program_id, $copy->program_id);
        $this->assertSame(
            $old->subjects()->pluck('subject_id')->sort()->values()->all(),
            $copy->subjects()->pluck('subject_id')->sort()->values()->all(),
        );
        $this->assertFalse($old->fresh()->is_active);
    }

    public function test_registrar_builds_a_prospectus(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsed = $this->program('BSEd', Department::College);
        $curriculum = Curriculum::query()->create(['program_id' => $bsed->id, 'code' => 'BSED-X', 'name' => 'BSEd X']);
        $ge1 = Subject::query()->create(['code' => 'GE1', 'name' => 'Understanding the Self', 'department' => Department::College, 'units' => 3]);

        $rm = Livewire::test(BuilderRelationManager::class, ['ownerRecord' => $curriculum, 'pageClass' => EditCurriculum::class]);
        $rm->callTableAction('create', data: ['grade_level_id' => $this->level('COL1')->id, 'term_type' => 'first_semester', 'subject_id' => $ge1->id])
            ->assertHasNoTableActionErrors();
        $rm->callTableAction('create', data: ['grade_level_id' => $this->level('COL2')->id, 'term_type' => 'first_semester', 'subject_id' => $ge1->id])
            ->assertHasTableActionErrors(['subject_id' => 'unique']);

        $this->assertSame(1, $curriculum->subjects()->count());
        $rm->assertSee('Understanding the Self')->assertSee('First Year · First Semester')->assertSee('3.0/0.0');
        $this->get(CurriculumResource::getUrl('view', ['record' => $curriculum]))->assertOk()->assertSee('BSEd X')
            ->assertSee('First Year')->assertSee('TOTAL ACADEMIC UNIT(S): 3.0');
        $this->get(CurriculumResource::getUrl('edit', ['record' => $curriculum]))->assertOk();
        $this->get(CurriculumResource::getUrl('index'))->assertOk()->assertSee('BSEd');
    }

    public function test_register_college_student_with_course_and_curriculum(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        [$bsed, $old] = $this->bsedVersions();

        Livewire::test(CreateStudent::class)
            ->fillForm(['last_name' => 'Reyes', 'first_name' => 'Ana', 'sex' => 'female', 'program_id' => $bsed->id])
            ->assertSchemaStateSet(['curriculum_id' => Curriculum::latestFor($bsed)->id])
            ->fillForm(['curriculum_id' => $old->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $student = Student::query()->sole();
        $this->assertSame($bsed->id, $student->program_id);
        $this->assertSame($old->id, $student->curriculum_id);

        // Enrolling from the form uses the student's curriculum.
        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->firstSem->id, 'grade_level_id' => $this->level('COL1')->id])
            ->assertSchemaStateSet(['program_id' => $bsed->id, 'curriculum_id' => $old->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['EDUC101', 'GE1'], $this->codes(Enrollment::query()->sole()));
    }

    public function test_grade_level_subjects_tab_is_only_for_nursery_to_grade_10(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $this->curriculum($this->level('G7'), TermType::FullYear, ['ENG7']);

        $this->get(GradeLevelResource::getUrl('edit', ['record' => $this->level('G7')]))->assertOk();
        $this->get(GradeLevelResource::getUrl('edit', ['record' => $this->level('COL1')]))->assertOk();

        $this->assertTrue(CurriculumSubjectsRelationManager::canViewForRecord($this->level('G7'), EditGradeLevel::class));
        $this->assertFalse(CurriculumSubjectsRelationManager::canViewForRecord($this->level('G11'), EditGradeLevel::class));
        $this->assertFalse(CurriculumSubjectsRelationManager::canViewForRecord($this->level('COL1'), EditGradeLevel::class));

        Livewire::test(CurriculumSubjectsRelationManager::class, ['ownerRecord' => $this->level('G7'), 'pageClass' => EditGradeLevel::class])
            ->assertSee('ENG7');
    }
}
