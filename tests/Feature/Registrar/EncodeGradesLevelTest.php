<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/** Encode grades asks first for College, Senior High or Pre-Nursery to Grade 10, then lists only that level. */
class EncodeGradesLevelTest extends RegistrarTestCase
{
    public function test_level_is_chosen_before_encoding_and_limits_terms_and_sections(): void
    {
        $this->actingAs($user = $this->userWithRole('registrar'));
        $service = app(EnrollmentService::class);

        $g4 = $this->level('G4');
        $this->curriculum($g4, TermType::FullYear, ['MATH4']);
        $basicSection = $this->section($g4, 'Rizal');
        $service->enroll(Student::factory()->create(), $this->fullYear, $g4, null, $basicSection);

        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $collegeSection = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $service->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $bsit, $collegeSection);
        // Grade Sheets lists only the user's own classes.
        $this->assignInstructor($user, $basicSection, 'MATH4', $this->fullYear);
        $this->assignInstructor($user, $collegeSection, 'ITCC 001', $this->firstSem);

        // Nothing below the level choice shows until a level is picked.
        $page = Livewire::test(EncodeGrades::class)
            ->assertSet('data.level', null)
            ->assertSet('data.term_id', null)
            ->assertFormFieldIsHidden('section_id');

        $sections = fn () => (fn () => $this->sectionOptions((string) $this->data['term_id'], $this->data['level']))->call($page->instance());

        // Pre-Nursery to Grade 10: the full school year, and only basic education sections.
        $page->fillForm(['level' => 'basic'])
            ->assertSet('data.term_id', $this->fullYear->id)
            ->assertFormFieldIsVisible('section_id');
        $this->assertSame([$basicSection->id], $sections()->keys()->all());

        // College: the semester, and only college sections.
        $page->fillForm(['level' => 'college'])
            ->assertSet('data.term_id', $this->firstSem->id)
            ->assertSet('data.section_id', null);
        $this->assertSame([$collegeSection->id], $sections()->keys()->all());

        // Senior High has no sections here, so none are offered.
        $page->fillForm(['level' => 'senior_high']);
        $this->assertSame([], $sections()->keys()->all());
    }

    public function test_level_can_be_opened_from_the_link(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::withQueryParams(['level' => 'college'])->test(EncodeGrades::class)
            ->assertSet('data.level', 'college')
            ->assertSet('data.term_id', $this->firstSem->id);

        Livewire::withQueryParams(['level' => 'unknown'])->test(EncodeGrades::class)
            ->assertSet('data.level', null);
    }
}
