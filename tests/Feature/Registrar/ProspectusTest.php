<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\CreateCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\EditCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\RelationManagers\CurriculumSubjectsRelationManager;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ProspectusService;
use Database\Seeders\BsitCurriculum2021Seeder;
use Livewire\Livewire;

class ProspectusTest extends RegistrarTestCase
{
    public function test_bsit_2021_prospectus_totals_match_the_printed_one(): void
    {
        $this->seed(BsitCurriculum2021Seeder::class);
        $curriculum = Curriculum::query()->where('code', 'BSIT-2021')->sole();

        $p = app(ProspectusService::class)->build($curriculum);

        $this->assertCount(1, $p['years']);
        $this->assertSame('First Year', $p['years'][0]['label']);
        [$first, $second, $summer] = $p['years'][0]['terms'];

        $this->assertSame(['First Semester', 'Second Semester', 'SUMMER'], [$first['label'], $second['label'], $summer['label']]);
        $this->assertEquals(['lec_hours' => 378, 'lab_hours' => 36, 'lec_units' => 21, 'lab_units' => 2, 'units' => 23], $first['totals']);
        $this->assertEquals(['lec_hours' => 396, 'lab_hours' => 18, 'lec_units' => 22, 'lab_units' => 1, 'units' => 23], $second['totals']);
        $this->assertEquals(['lec_hours' => 162, 'lab_hours' => 54, 'lec_units' => 9, 'lab_units' => 3, 'units' => 12], $summer['totals']);

        $itcc003 = collect($second['subjects'])->firstWhere('code', 'ITCC 003');
        $this->assertSame('ITCC 002', $itcc003['prerequisites']);
        $this->assertSame(['ITCC 001', 'ITCC 002'], array_slice(array_column($first['subjects'], 'code'), 0, 2), 'Order numbers respected');

        $this->assertSame(3.0, (float) Subject::query()->where('code', 'ITCC 001')->value('units'), 'Total units = lec + lab');
    }

    public function test_prospectus_page_and_pdf(): void
    {
        $this->seed(BsitCurriculum2021Seeder::class);
        $curriculum = Curriculum::query()->where('code', 'BSIT-2021')->sole();
        $this->actingAs($this->userWithRole('teacher'));

        $this->get(CurriculumResource::getUrl('view', ['record' => $curriculum]))->assertOk()
            ->assertSee('BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY')
            ->assertSee('2021 - 2022')
            ->assertSee('Second Semester')
            ->assertSee('TOTAL ACADEMIC UNIT(S): 23.0')
            ->assertSee('TOTAL ACADEMIC UNIT(S): 12.0');

        $pdf = $this->get(route('documents.prospectus', $curriculum))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_create_curriculum_with_course_major_and_year_from_to(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsed = $this->program('BSEd', Department::College);

        Livewire::test(CreateCurriculum::class)
            ->fillForm(['program_id' => $bsed->id, 'major' => 'English', 'year_from' => 2021, 'reference' => 'CMO No. 75 s. 2017'])
            ->assertSchemaStateSet(['year_to' => 2022])
            ->call('create')
            ->assertHasNoFormErrors();

        $c = Curriculum::query()->sole();
        $this->assertSame(['BSED-E-2021', 'BSEd major in English Curriculum 2021-2022', '2021-2022', 'English'],
            [$c->code, $c->name, $c->effective_school_year, $c->major]);

        // Same course, major and year again is rejected; a different major is fine.
        Livewire::test(CreateCurriculum::class)
            ->fillForm(['program_id' => $bsed->id, 'major' => 'English', 'year_from' => 2021, 'year_to' => 2022])
            ->call('create')
            ->assertHasFormErrors(['year_from']);

        Livewire::test(CreateCurriculum::class)
            ->fillForm(['program_id' => $bsed->id, 'major' => 'Mathematics', 'year_from' => 2021, 'year_to' => 2022])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, Curriculum::query()->count());
    }

    public function test_builder_filters_by_year_and_term_and_creates_subjects_inline(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $this->seed(BsitCurriculum2021Seeder::class);
        $curriculum = Curriculum::query()->where('code', 'BSIT-2021')->sole();
        $this->get(CurriculumResource::getUrl('edit', ['record' => $curriculum]))->assertOk();

        $rm = Livewire::test(CurriculumSubjectsRelationManager::class, ['ownerRecord' => $curriculum, 'pageClass' => EditCurriculum::class]);

        // Default filter: First Year, First Semester.
        $rm->assertSee('ITCC 001')->assertSee('36.0/18.0')->assertSee('2.0/1.0')->assertDontSee('ITCC 003');
        $rm->filterTable('term_type', 'second_semester')->assertSee('ITCC 003')->assertDontSee('ITCC 001');
        $rm->searchTable('GECC')->assertSee('GECC 003')->assertDontSee('ITCC 003');

        // Create a brand-new subject while adding it to 1st year 2nd sem.
        $rm->searchTable('')->callTableAction('create', data: [
            'grade_level_id' => $this->level('COL1')->id,
            'term_type' => 'second_semester',
            'subject_id' => Subject::query()->create([
                'code' => 'ITEL 001', 'name' => 'IT Elective', 'department' => Department::College,
                'lec_units' => 2, 'lab_units' => 1, 'lec_hours' => 36, 'lab_hours' => 18, 'subject_group' => 'Electives',
            ])->id,
            'sort_order' => 9,
            'prerequisites' => [Subject::query()->where('code', 'ITCC 002')->value('id')],
        ])->assertHasNoTableActionErrors();

        $p = app(ProspectusService::class)->build($curriculum->fresh());
        $this->assertSame(26.0, $p['years'][0]['terms'][1]['totals']['units']);
    }

    public function test_subject_form_fills_hours_from_units(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(\App\Modules\Registrar\Filament\Resources\Subjects\Pages\ManageSubjects::class)
            ->mountAction('create')
            ->setActionData(['department' => 'college', 'lec_units' => 2, 'lab_units' => 1])
            ->assertActionDataSet(['lec_hours' => 36.0, 'lab_hours' => 18.0]);
    }
}
