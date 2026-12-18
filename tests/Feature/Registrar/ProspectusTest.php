<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\CreateCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\EditCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\RelationManagers\CurriculumSubjectsRelationManager;
use App\Modules\Registrar\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ProspectusService;
use Database\Seeders\BsitCurricula20202021Seeder;
use Livewire\Livewire;

class ProspectusTest extends RegistrarTestCase
{
    private function bsitCurriculum(ClassSchedule $class = ClassSchedule::Regular): Curriculum
    {
        return Curriculum::query()->where('class_schedule', $class)
            ->whereHas('program', fn ($q) => $q->where('code', $class === ClassSchedule::Regular ? 'BSIT' : 'BSIT - EP'))->sole();
    }

    /**
     * @param  array<int, array<int, array{0: int, 1: int, 2: int, 3: int, 4: int}>>  $printed  year => term => [lec hrs, lab hrs, lec units, lab units, units]
     * @param  array<string, mixed>  $prospectus
     */
    private function assertTermTotals(array $printed, array $prospectus): void
    {
        foreach ($printed as $y => $terms) {
            $this->assertCount(count($terms), $prospectus['years'][$y]['terms'], $prospectus['years'][$y]['label']);
            foreach ($terms as $t => [$lecH, $labH, $lecU, $labU, $units]) {
                $this->assertEquals(
                    ['lec_hours' => $lecH, 'lab_hours' => $labH, 'lec_units' => $lecU, 'lab_units' => $labU, 'units' => $units],
                    $prospectus['years'][$y]['terms'][$t]['totals'],
                    "{$prospectus['years'][$y]['label']} {$prospectus['years'][$y]['terms'][$t]['label']}",
                );
            }
        }
    }

    public function test_bsit_2020_prospectus_totals_match_the_printed_one(): void
    {
        $this->seed(BsitCurricula20202021Seeder::class);
        $curriculum = $this->bsitCurriculum();
        $this->assertSame('2020-2021', $curriculum->effective_school_year);

        $p = app(ProspectusService::class)->build($curriculum);

        $this->assertSame(['First Year', 'Second Year', 'Third Year', 'Fourth Year'], array_column($p['years'], 'label'));
        $this->assertSame('COLLEGE REGULAR', $p['department_line']);
        $this->assertSame(['First Semester', 'Second Semester', 'SUMMER'], array_column($p['years'][0]['terms'], 'label'));
        $this->assertSame(['PWC 002', 'GECC 006', 'ITBC 004'], array_column($p['years'][0]['terms'][2]['subjects'], 'code'));

        // Every term total of BSIT.pdf, Summer on its own: [lec hrs, lab hrs, lec units, lab units, units].
        $this->assertTermTotals([
            [[360, 54, 20, 3, 23], [378, 36, 21, 2, 23], [144, 18, 8, 1, 9]],
            [[360, 54, 20, 3, 23], [342, 72, 19, 4, 23], [126, 36, 7, 2, 9]],
            [[324, 108, 18, 6, 24], [306, 126, 17, 7, 24], [144, 18, 8, 1, 9]],
            [[144, 18, 8, 1, 9], [18, 90, 1, 5, 6]],
        ], $p);

        // "Total academic units for course ...: 182.0"
        $this->assertEquals([182, 147, 35], [$p['total_units'], $p['total_lec_units'], $p['total_lab_units']]);

        // Multiple prerequisites and the elective subject list.
        $dance = collect($p['years'][1]['terms'][0]['subjects'])->firstWhere('code', 'GEPE 003');
        $this->assertSame('GEPE 002, GEPE 001', $dance['prerequisites']);
        $this->assertSame([
            'GE Elective 1' => "GEEL 001(Gender and Society) , GEEL 001B(GE Elective 1 (Environmental Science)) , GEEL 001C(GE Elective 1 (People and the Earth's Ecosystem))",
            'GE Elective 2' => 'GEEL 002(GE Elective 2 (Philippine Indigenous Communities)) , GEEL 002B(GE Elective 2 (Philippine Popular Culture)) , GEEL 002C(GE Elective 2 (Indigenous Creative Crafts))',
        ], $p['electives']);

        // Re-running the seeder changes nothing.
        $this->seed(BsitCurricula20202021Seeder::class);
        $this->assertSame(61, $curriculum->subjects()->count());
        $this->assertSame(1, Curriculum::query()->where('program_id', $curriculum->program_id)->count());

        $itcc003 = collect($p['years'][0]['terms'][1]['subjects'])->firstWhere('code', 'ITCC 003');
        $this->assertSame('ITCC 002', $itcc003['prerequisites']);
        $this->assertSame(['GECC 001', 'GECC 002'], array_slice(array_column($p['years'][0]['terms'][0]['subjects'], 'code'), 0, 2), 'Order numbers respected');

        $this->assertSame(3.0, (float) Subject::query()->where('code', 'ITCC 001')->value('units'), 'Total units = lec + lab');
    }

    public function test_bsit_evening_2020_prospectus_totals_match_the_printed_one(): void
    {
        $this->seed(BsitCurricula20202021Seeder::class);
        $curriculum = $this->bsitCurriculum(ClassSchedule::Evening);

        $this->assertSame('BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY (EVENING PROGRAM)', $curriculum->program_title);
        $this->assertSame(ClassSchedule::Evening, $curriculum->program->class_schedule);

        $p = app(ProspectusService::class)->build($curriculum);
        $this->assertSame('COLLEGE EVENING', $p['department_line']);
        $this->assertSame(['First Year', 'Second Year', 'Third Year', 'Fourth Year', 'Fifth Year'], array_column($p['years'], 'label'));

        // Every term total of BSIT (EVENING).pdf, Summer on its own.
        $this->assertTermTotals([
            [[288, 18, 16, 1, 17], [306, 0, 17, 0, 17], [108, 0, 6, 0, 6]],
            [[270, 36, 15, 2, 17], [252, 54, 14, 3, 17], [90, 18, 5, 1, 6]],
            [[234, 90, 13, 5, 18], [234, 90, 13, 5, 18], [72, 36, 4, 2, 6]],
            [[252, 72, 14, 4, 18], [252, 72, 14, 4, 18], [108, 0, 6, 0, 6]],
            [[162, 54, 9, 3, 12], [18, 90, 1, 5, 6]],
        ], $p);

        $this->assertEquals([182, 147, 35], [$p['total_units'], $p['total_lec_units'], $p['total_lab_units']]);
        $this->assertSame(61, $curriculum->subjects()->count());
        $this->assertSame(['GE Elective 1', 'GE Elective 2'], array_keys($p['electives']));

        // Same subjects are shared with the Regular curriculum (one subject record per code).
        $this->assertSame(1, Subject::query()->where('code', 'ITCC 003')->count());
        $itcc003 = collect($p['years'][1]['terms'][2]['subjects'])->firstWhere('code', 'ITCC 003'); // 2nd year Summer
        $this->assertSame('ITCC 002', $itcc003['prerequisites']);
    }

    public function test_prospectus_page_and_pdf(): void
    {
        $this->seed(BsitCurricula20202021Seeder::class);
        $curriculum = $this->bsitCurriculum();
        $this->actingAs($this->teacherWithPages('registrar.curricula'));

        $this->get(CurriculumResource::getUrl('view', ['record' => $curriculum]))->assertOk()
            ->assertSee('BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY')
            ->assertSee('2020 - 2021')
            ->assertSee('Second Semester')
            ->assertSee('SUMMER')
            ->assertSee('TOTAL ACADEMIC UNIT(S): 23.0')
            ->assertSee('TOTAL ACADEMIC UNIT(S): 9.0');

        $pdf = $this->get(route('documents.prospectus', $curriculum))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_create_curriculum_with_course_major_and_year_from_to(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsed = $this->program('BSEd', Department::College);

        Livewire::test(CreateCurriculum::class)
            ->fillForm(['level' => 'college', 'program_id' => $bsed->id, 'major' => 'English', 'year_from' => 2021, 'reference' => 'CMO No. 75 s. 2017'])
            ->assertSchemaStateSet(['year_to' => 2022])
            ->call('create')
            ->assertHasNoFormErrors();

        $c = Curriculum::query()->sole();
        $this->assertSame(['BSED-E-2021', 'BSEd major in English Curriculum 2021-2022', '2021-2022', 'English'],
            [$c->code, $c->name, $c->effective_school_year, $c->major]);

        // Same course, major and year again is rejected; a different major is fine.
        Livewire::test(CreateCurriculum::class)
            ->fillForm(['level' => 'college', 'program_id' => $bsed->id, 'major' => 'English', 'year_from' => 2021, 'year_to' => 2022])
            ->call('create')
            ->assertHasFormErrors(['year_from']);

        Livewire::test(CreateCurriculum::class)
            ->fillForm(['level' => 'college', 'program_id' => $bsed->id, 'major' => 'Mathematics', 'year_from' => 2021, 'year_to' => 2022])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(2, Curriculum::query()->count());
    }

    public function test_builder_filters_by_year_and_term_and_creates_subjects_inline(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $this->seed(BsitCurricula20202021Seeder::class);
        $curriculum = $this->bsitCurriculum();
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
        $this->assertSame(26.0, $p['years'][0]['terms'][1]['totals']['units']); // 23 printed + 3
    }

    public function test_subject_form_fills_hours_from_units(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(ManageSubjects::class)
            ->mountAction('create')
            ->setActionData(['department' => 'college', 'lec_units' => 2, 'lab_units' => 1])
            ->assertActionDataSet(['lec_hours' => 36.0, 'lab_hours' => 18.0]);
    }
}
