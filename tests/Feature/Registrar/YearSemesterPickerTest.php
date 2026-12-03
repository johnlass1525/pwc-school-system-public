<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Models\SchoolYear;
use Livewire\Livewire;

/** School year and semester are two dropdowns (not one "2026-2027 1st Semester" list). */
class YearSemesterPickerTest extends RegistrarTestCase
{
    public function test_enroll_form_has_school_year_and_semester_dropdowns(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $next = SchoolYear::query()->create(['name' => '2027-2028', 'starts_on' => '2027-06-15', 'ends_on' => '2028-04-30']);
        $nextFirst = $next->terms()->create(['type' => TermType::FirstSemester]);

        $form = Livewire::test(CreateEnrollment::class)
            // Defaults: the current school year and semester (School years > Set as current).
            ->assertFormSet(['term_id_year' => '2026-2027', 'term_id' => $this->firstSem->id])
            ->assertFormFieldExists('term_id_year')
            ->assertFormFieldExists('term_id', fn ($field) => array_keys($field->getOptions()) === [$this->fullYear->id, $this->firstSem->id]
                && $field->getOptions()[$this->firstSem->id] === '1st Semester');

        // Another school year: only its semesters; the semester is picked when there is just one.
        $form->fillForm(['term_id_year' => '2027-2028'])
            ->assertFormSet(['term_id' => $nextFirst->id])
            ->assertFormFieldExists('term_id', fn ($field) => array_keys($field->getOptions()) === [$nextFirst->id]);
    }
}
