<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\CreateCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\ListCurricula;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/**
 * Curriculum versions for Pre-Nursery to Grade 10 (user decision 2026-12-04): when DepEd changes the Grade 7 subjects,
 * a new Junior High curriculum is made; new students take it and students already on the old one keep theirs.
 */
class GradeSchoolCurriculumTest extends RegistrarTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
        // The grade-level lists (Grade levels & subjects) as before.
        $this->curriculum($this->level('G7'), TermType::FullYear, ['MATH7', 'SCI7']);
        $this->curriculum($this->level('G8'), TermType::FullYear, ['MATH8']);
    }

    private function jhs(string $year, array $grade7Codes, bool $active = true): Curriculum
    {
        $curriculum = Curriculum::query()->create([
            'department' => Department::JuniorHigh, 'code' => "JHS-{$year}", 'name' => "JHS Curriculum {$year}",
            'effective_school_year' => $year, 'is_active' => $active,
        ]);

        return $this->curriculum($this->level('G7'), TermType::FullYear, $grade7Codes, null, $curriculum);
    }

    /** @return array<int, string> */
    private function codes($enrollment): array
    {
        return $enrollment->subjects()->with('subject')->get()->pluck('subject.code')->sort()->values()->all();
    }

    public function test_new_curriculum_for_junior_high_starts_from_the_grade_level_subjects(): void
    {
        Livewire::withQueryParams(['level' => 'bed'])->test(CreateCurriculum::class)
            ->fillForm(['level' => 'bed', 'department' => Department::JuniorHigh->value])
            ->assertFormFieldIsHidden('program_id')
            ->assertFormFieldIsHidden('major')
            ->assertFormFieldIsVisible('copy_grade_level_subjects')
            ->fillForm(['year_from' => 2026, 'year_to' => 2027, 'copy_grade_level_subjects' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $curriculum = Curriculum::query()->where('code', 'JHS-2026')->sole();
        $this->assertSame([Department::JuniorHigh, null, 'JHS Curriculum 2026-2027', 'regular'],
            [$curriculum->department, $curriculum->program_id, $curriculum->name, $curriculum->class_schedule->value]);
        $this->assertSame(['MATH7', 'MATH8', 'SCI7'], $curriculum->subjects()->with('subject')->get()->pluck('subject.code')->sort()->values()->all());
        $this->assertSame('JUNIOR HIGH SCHOOL', $curriculum->program_title);

        // Listed on the Basic Education tab; Build and Prospectus open.
        Livewire::test(ListCurricula::class)->set('activeTab', 'bed')->assertCanSeeTableRecords([$curriculum]);
        $this->get(\App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource::getUrl('edit', ['record' => $curriculum]))->assertOk();
        $this->get(\App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource::getUrl('view', ['record' => $curriculum]))->assertOk()->assertSee('JUNIOR HIGH SCHOOL');

        // The same year twice is refused.
        Livewire::test(CreateCurriculum::class)
            ->fillForm(['level' => 'bed', 'department' => Department::JuniorHigh->value, 'year_from' => 2026, 'year_to' => 2027])
            ->call('create')
            ->assertHasErrors(['data.year_from']);
    }

    public function test_enrollment_uses_the_newest_curriculum_and_students_keep_theirs(): void
    {
        $service = app(EnrollmentService::class);

        // No Junior High curriculum yet: the grade level's list.
        $before = $service->enroll(Student::factory()->create(), $this->fullYear, $this->level('G7'));
        $this->assertSame([null, ['MATH7', 'SCI7']], [$before->curriculum_id, $this->codes($before)]);

        // DepEd changes Grade 7: new students take the new curriculum.
        $old = $this->jhs('2026-2027', ['MATH7', 'SCI7']);
        $new = $this->jhs('2027-2028', ['MATH7', 'SCI7', 'ROBOTICS7']);
        $student = Student::factory()->create();
        $enrollment = $service->enroll($student, $this->fullYear, $this->level('G7'));
        $this->assertSame([$new->id, ['MATH7', 'ROBOTICS7', 'SCI7']], [$enrollment->curriculum_id, $this->codes($enrollment)]);
        $this->assertSame([$new->id, null], [$student->fresh()->curriculum_id, $student->fresh()->program_id]);

        // A student admitted under the old curriculum keeps it.
        $continuing = Student::factory()->create(['curriculum_id' => $old->id]);
        $this->assertSame($old->id, $service->enroll($continuing, $this->fullYear, $this->level('G7'))->curriculum_id);

        // Grade 8 is not in either curriculum: the grade level's list.
        $grade8 = $service->enroll(Student::factory()->create(), $this->fullYear, $this->level('G8'));
        $this->assertSame([null, ['MATH8']], [$grade8->curriculum_id, $this->codes($grade8)]);
    }

    public function test_class_programs_offers_the_grade_level_curriculum(): void
    {
        $new = $this->jhs('2027-2028', ['ROBOTICS7']);

        Livewire::test(ClassPrograms::class)
            ->fillForm(['level' => 'bed', 'bed_grade_level_id' => $this->level('G7')->id])
            ->assertSet('data.bed_curriculum_id', $new->id)
            ->assertSee('ROBOTICS7 - ROBOTICS7')
            ->assertDontSee('SCI7 - SCI7')
            // No curriculum: the grade level's own list.
            ->fillForm(['bed_curriculum_id' => null])
            ->assertSee('SCI7 - SCI7');
    }
}
