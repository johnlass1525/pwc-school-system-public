<?php

namespace Tests\Feature\Registrar;

use App\Modules\Accounting\Filament\Pages\OtherSchoolFees;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\ListSchoolYears;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/**
 * The current school year and semester are set together on School years; every school year / semester dropdown
 * starts on them, and Pre-Nursery to Grade 10 and Senior High (full-year enrollment) start on the Full year.
 */
class DefaultTermTest extends RegistrarTestCase
{
    public function test_school_years_page_sets_the_current_school_year_and_semester_together(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $next = SchoolYear::query()->create(['name' => '2027-2028', 'starts_on' => '2027-06-15', 'ends_on' => '2028-04-30']);
        $nextFull = $next->terms()->create(['type' => TermType::FullYear]);
        $nextFirst = $next->terms()->create(['type' => TermType::FirstSemester]);
        $nextSecond = $next->terms()->create(['type' => TermType::SecondSemester]);

        Livewire::test(ListSchoolYears::class)
            ->assertActionExists(TestAction::make('makeCurrent')->table($next))
            ->callAction(TestAction::make('makeCurrent')->table($next), ['term_id' => $nextSecond->id])
            ->assertHasNoActionErrors();

        $this->assertTrue($next->fresh()->is_current);
        $this->assertFalse($this->year->fresh()->is_current);
        $this->assertSame([$nextSecond->id], Term::query()->where('is_current', true)->pluck('id')->all());
        $this->assertSame($nextSecond->id, Term::defaultFor(Department::College)->id);
        $this->assertSame($nextFull->id, Term::defaultFor(Department::SeniorHigh)->id);
        $this->assertSame($nextFull->id, Term::defaultFor(Department::Elementary)->id);
        $this->assertNotSame($nextFirst->id, Term::current()->id);
    }

    public function test_enrollment_starts_on_the_current_semester_and_moves_to_full_year_for_basic_ed_and_senior_high(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        $form = Livewire::test(CreateEnrollment::class)->assertSet('data.term_id', $this->firstSem->id);

        $form->fillForm(['grade_level_id' => $this->level('G11')->id])->assertSet('data.term_id', $this->fullYear->id);
        $form->fillForm(['grade_level_id' => $this->level('COL1')->id])->assertSet('data.term_id', $this->firstSem->id);
        $form->fillForm(['grade_level_id' => $this->level('PN')->id])->assertSet('data.term_id', $this->fullYear->id);
    }

    public function test_class_programs_use_the_full_year_for_senior_high(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $academics = $this->program('ACADEMICS', Department::SeniorHigh);
        $bsit = $this->program('BSIT', Department::College);

        // Basic Education (Senior High here) runs on the Full year; College on the current semester.
        Livewire::test(ClassPrograms::class)
            ->assertSet('data.term_id', $this->firstSem->id)
            ->fillForm(['level' => 'bed', 'bed_grade_level_id' => $this->level('G11')->id, 'bed_program_id' => $academics->id])
            ->assertSet('data.term_id', $this->fullYear->id)
            ->fillForm(['level' => 'college', 'program_id' => $bsit->id])
            ->assertSet('data.term_id', $this->firstSem->id);
    }

    public function test_other_school_fees_follow_the_students_level(): void
    {
        $this->actingAs($this->userWithRole('cashier'));
        $shs = Student::factory()->create(['grade_level_id' => $this->level('G11')->id]);
        $college = Student::factory()->create(['grade_level_id' => $this->level('COL1')->id]);

        Livewire::test(OtherSchoolFees::class)
            ->fillForm(['student_id' => $shs->id])
            ->assertSet('data.term_id', $this->fullYear->id)
            ->assertSet('data.term_id_year', '2026-2027')
            ->assertFormFieldExists('term_id', fn ($field) => array_keys($field->getOptions()) === [$this->fullYear->id])
            ->fillForm(['student_id' => $college->id])
            ->assertSet('data.term_id', $this->firstSem->id);
    }
}
