<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\CreateCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\EditCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\ListCurricula;
use Livewire\Livewire;

/** Registrar setup > Curriculum: College and Basic Education (Senior High strands) apart. */
class CurriculumSplitTest extends RegistrarTestCase
{
    public function test_list_has_college_and_basic_education_tabs_and_new_follows_the_tab(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $this->program('BSIT', Department::College));
        $stem = $this->curriculum($this->level('G11'), TermType::FirstSemester, ['ORALCOM'], $this->program('ACADEMICS', Department::SeniorHigh));

        $this->get(CurriculumResource::getUrl('index'))->assertOk()->assertSee('Curriculum');

        Livewire::test(ListCurricula::class)
            ->assertCanSeeTableRecords([$bsit])->assertCanNotSeeTableRecords([$stem])
            ->set('activeTab', 'bed')
            ->assertCanSeeTableRecords([$stem])->assertCanNotSeeTableRecords([$bsit]);

        Livewire::withQueryParams(['level' => 'bed'])->test(CreateCurriculum::class)->assertSet('data.level', 'bed');
    }

    public function test_new_curriculum_asks_college_or_basic_education_and_lists_its_courses(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $academics = $this->program('ACADEMICS', Department::SeniorHigh);

        Livewire::test(CreateCurriculum::class)
            ->assertFormFieldIsHidden('program_id')
            ->fillForm(['level' => 'college'])
            ->assertFormFieldExists('program_id', fn ($field) => array_keys(array_replace(...array_values($field->getOptions()))) === [$bsit->id])
            ->fillForm(['level' => 'bed'])
            ->assertFormFieldIsHidden('program_id')
            ->fillForm(['level' => 'bed', 'department' => Department::SeniorHigh->value])
            ->assertFormFieldExists('program_id', fn ($field) => $field->getLabel() === 'Strand'
                && in_array($academics->id, array_keys(array_replace(...array_values($field->getOptions()))), true)
                && ! in_array($bsit->id, array_keys(array_replace(...array_values($field->getOptions()))), true));

        // An existing curriculum opens on its own side (and can't move to the other).
        $stem = $this->curriculum($this->level('G11'), TermType::FirstSemester, ['ORALCOM'], $academics);
        Livewire::test(EditCurriculum::class, ['record' => $stem->getRouteKey()])
            ->assertSet('data.level', 'bed')
            ->assertFormFieldIsDisabled('level');
    }
}
