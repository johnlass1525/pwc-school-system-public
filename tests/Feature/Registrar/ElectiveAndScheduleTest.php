<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\CreateCurriculum;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Modules\Registrar\Filament\Resources\Enrollments\RelationManagers\SubjectsRelationManager;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\PrerequisiteService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

class ElectiveAndScheduleTest extends RegistrarTestCase
{
    public function test_regular_and_evening_curricula_of_the_same_course_and_year(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);

        foreach (['regular', 'evening'] as $schedule) {
            Livewire::test(CreateCurriculum::class)
                ->fillForm(['level' => 'college', 'program_id' => $bsit->id, 'class_schedule' => $schedule, 'year_from' => 2021, 'year_to' => 2022])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        $this->assertSame(['BSIT-2021', 'BSIT-EVE-2021'], Curriculum::query()->orderBy('id')->pluck('code')->all());
        $evening = Curriculum::query()->where('code', 'BSIT-EVE-2021')->sole();
        $this->assertSame('BSIT Evening Curriculum 2021-2022', $evening->name);
        $this->assertSame(ClassSchedule::Evening, $evening->class_schedule);
        $this->assertStringContainsString('Evening', $evening->label);

        // A second Evening 2021-2022 is rejected.
        Livewire::test(CreateCurriculum::class)
            ->fillForm(['level' => 'college', 'program_id' => $bsit->id, 'class_schedule' => 'evening', 'year_from' => 2021, 'year_to' => 2022])
            ->call('create')
            ->assertHasFormErrors(['year_from']);

        // New students default to the Regular set; Evening is chosen explicitly.
        $this->assertSame('BSIT-2021', Curriculum::latestFor($bsit)->code);
        $this->assertSame('BSIT-EVE-2021', Curriculum::latestFor($bsit, ClassSchedule::Evening)->code);
    }

    public function test_student_form_picks_class_then_shows_only_curriculum_years(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $regular21 = Curriculum::query()->create(['program_id' => $bsit->id, 'code' => 'BSIT-2021', 'name' => 'BSIT Curriculum 2021-2022', 'effective_school_year' => '2021-2022']);
        $regular25 = Curriculum::query()->create(['program_id' => $bsit->id, 'code' => 'BSIT-2025', 'name' => 'BSIT Curriculum 2025-2026', 'effective_school_year' => '2025-2026']);
        $evening21 = Curriculum::query()->create(['program_id' => $bsit->id, 'class_schedule' => 'evening', 'code' => 'BSIT-EVE-2021', 'name' => 'BSIT Evening Curriculum 2021-2022', 'effective_school_year' => '2021-2022']);

        $form = Livewire::test(\App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent::class)
            ->fillForm(['last_name' => 'Cruz', 'first_name' => 'Lea', 'sex' => 'female', 'program_id' => $bsit->id])
            ->assertSchemaStateSet(['class_schedule' => ClassSchedule::Regular, 'curriculum_id' => $regular25->id])
            ->assertSee('2025-2026')
            ->assertDontSee('BSIT Curriculum 2025-2026');

        // Evening narrows the list to evening curricula and picks the newest one.
        $form->fillForm(['class_schedule' => 'evening'])
            ->assertSchemaStateSet(['curriculum_id' => $evening21->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $student = Student::query()->sole();
        $this->assertSame($evening21->id, $student->curriculum_id);
        $this->assertSame($bsit->id, $student->program_id);
        $this->assertNotNull($regular21->id);
    }

    public function test_evening_curricula_can_use_fifth_year(): void
    {
        $this->assertSame('5th Year College', GradeLevel::query()->where('code', 'COL5')->value('name'));
        $this->assertTrue(GradeLevel::query()->where('code', 'COL5')->value('sort_order') > GradeLevel::query()->where('code', 'COL4')->value('sort_order'));
    }

    /** BSIT-like curriculum with a "GE Elective 1" slot and options, plus a subject that requires the slot. */
    private function electiveSetup(): array
    {
        $bsit = $this->program('BSIT', Department::College);
        $col1 = $this->level('COL1');
        $curriculum = $this->curriculum($col1, TermType::FirstSemester, ['GEEL 001A'], $bsit);
        $this->curriculum($col1, TermType::SecondSemester, ['ADV 101'], $bsit, $curriculum);

        $slot = $curriculum->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'GEEL 001A'))->sole();
        $gender = Subject::query()->create(['code' => 'GEEL 001', 'name' => 'Gender and Society', 'department' => Department::College, 'lec_units' => 3]);
        $env = Subject::query()->create(['code' => 'GEEL 001B', 'name' => 'Environmental Science', 'department' => Department::College, 'lec_units' => 3]);
        $slot->options()->attach([$gender->id, $env->id]);

        $curriculum->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'ADV 101'))->sole()
            ->prerequisites()->attach($slot->subject_id);

        return [$bsit, $curriculum, $gender];
    }

    public function test_choosing_an_elective_option_and_passing_it_fulfils_the_slot(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        [$bsit, $curriculum, $gender] = $this->electiveSetup();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);
        $line = $enrollment->subjects()->sole();

        Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $enrollment, 'pageClass' => ViewEnrollment::class])
            ->callAction(TestAction::make('chooseElective')->table($line), data: ['subject_id' => $gender->id])
            ->assertHasNoActionErrors();

        $this->assertSame('GEEL 001', $line->fresh()->subject->code);

        foreach (['prelim', 'midterm', 'final'] as $p) {
            app(GradingService::class)->encode($line->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $p, $this->collegePercent(2.00));
        }

        // Prerequisite on the slot is met by the passed option.
        $this->assertCount(0, app(PrerequisiteService::class)->unmetForSubject($student->fresh(), $curriculum, Subject::query()->where('code', 'ADV 101')->sole()));

        // Checklist: the slot is Passed, taken as the option; the option is not listed as "other".
        $c = app(ChecklistService::class)->build($student->fresh());
        $row = collect($c['terms'][0]['rows'])->firstWhere('code', 'GEEL 001A');
        $this->assertSame(['Passed', 'GEEL 001 Gender and Society'], [$row['status'], $row['taken_as']]);
        $this->assertSame([], $c['others']);
    }

    public function test_only_listed_options_can_be_chosen(): void
    {
        [$bsit, $curriculum] = $this->electiveSetup();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(EnrollmentService::class)->chooseElective(
            $enrollment->subjects()->sole(),
            Subject::query()->create(['code' => 'X1', 'name' => 'Not an option', 'department' => Department::College]),
        );
    }
}
