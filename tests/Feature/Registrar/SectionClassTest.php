<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Sections\Pages\CreateSection;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** College sections are Regular or Evening; students enroll in a section of their curriculum's class. */
class SectionClassTest extends RegistrarTestCase
{
    public function test_evening_students_enroll_only_in_evening_sections(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $regular = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $evening = Curriculum::query()->create(['program_id' => $bsit->id, 'class_schedule' => ClassSchedule::Evening,
            'code' => 'BSIT-EVE-TEST', 'name' => 'BSIT Evening test curriculum', 'effective_school_year' => '2018-2019']);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit, $evening);

        $day = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $night = $this->section($this->level('COL1'), 'BSIT 1-E', $bsit);
        $night->update(['class_schedule' => ClassSchedule::Evening]);
        $this->assertSame(ClassSchedule::Regular, $day->refresh()->class_schedule);

        $service = app(EnrollmentService::class);
        $eveningStudent = Student::factory()->create(['program_id' => $bsit->id, 'curriculum_id' => $evening->id]);
        $this->expectValidation(fn () => $service->enroll($eveningStudent, $this->firstSem, $this->level('COL1'), $bsit, $day), 'section_id');
        $this->assertSame($night->id, $service->enroll($eveningStudent, $this->firstSem, $this->level('COL1'), $bsit, $night)->section_id);

        $dayStudent = Student::factory()->create(['program_id' => $bsit->id, 'curriculum_id' => $regular->id]);
        $this->expectValidation(fn () => $service->enroll($dayStudent, $this->firstSem, $this->level('COL1'), $bsit, $night), 'section_id');
        $this->assertSame($day->id, $service->enroll($dayStudent, $this->firstSem, $this->level('COL1'), $bsit, $day)->section_id);

        $this->assertSame([$night->id], Section::query()->forClassOf($evening)->pluck('id')->all());
        $this->assertCount(2, Section::query()->forClassOf(null)->get());
    }

    public function test_new_sections_take_the_class_of_their_curriculum_or_course(): void
    {
        $service = app(ClassScheduleService::class);
        $ep = Program::query()->create(['code' => 'BSIT - EP', 'name' => 'BSIT EVENING', 'department' => Department::College,
            'class_schedule' => ClassSchedule::Evening]);

        $this->assertSame(ClassSchedule::Evening, $service->sectionFor($this->firstSem, $this->level('COL1'), $ep, 'EP 1-A')->class_schedule);
        $this->assertSame(ClassSchedule::Regular, $service->sectionFor($this->firstSem, $this->level('COL1'), $this->program('BSA', Department::College), 'BSA 1-A')->class_schedule);
        $this->assertSame(ClassSchedule::Evening, $service->sectionFor($this->firstSem, $this->level('COL2'), $this->program('BSA', Department::College), 'BSA 2-E', true, ClassSchedule::Evening)->class_schedule);
    }

    public function test_sections_page_sets_the_class_for_college(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(CreateSection::class)
            ->fillForm(['school_year_id' => $this->year->id, 'grade_level_id' => $this->level('COL1')->id, 'name' => 'IT 1-E',
                'class_schedule' => 'evening', 'capacity' => 35])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(ClassSchedule::Evening, Section::query()->where('name', 'IT 1-E')->sole()->class_schedule);
    }

    private function expectValidation(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail("Expected a {$field} error");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), json_encode($e->errors()));
        }
    }
}
