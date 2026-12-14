<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageBasicEducationFees;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageCollegeFees;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\Department;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Fee maintenance > Fees opens to two pages: College fees and BED / SHS fees. */
class FeePagesTest extends RegistrarTestCase
{
    private function fee(string $name, array $attrs = []): Fee
    {
        return Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Miscellaneous,
            'basis' => FeeBasis::Fixed, 'amount' => 100, 'name' => $name, ...$attrs]);
    }

    public function test_college_and_bed_fees_are_kept_on_their_own_pages(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $stem = $this->program('STEM', Department::SeniorHigh);
        $college = $this->fee('College library', ['department' => Department::College]);
        $collegeYear = $this->fee('College 1st year ID', ['grade_level_id' => $this->level('COL1')->id]);
        $jhs = $this->fee('JHS library', ['department' => Department::JuniorHigh]);
        $shs = $this->fee('STEM lab', ['department' => Department::SeniorHigh, 'program_id' => $stem->id]);
        $bsitFee = $this->fee('BSIT lab', ['department' => Department::College, 'program_id' => $bsit->id]);
        $everyone = $this->fee('Transcript request', ['category' => FeeCategory::OtherSchoolFee]);

        $this->actingAs($this->userWithRole('accountant'));

        // College page: College fees and fees for all departments; courses and year levels of College only.
        Livewire::test(ManageCollegeFees::class)
            ->set('activeTab', FeeCategory::Miscellaneous->value)
            // Course / strand starts blank: the fees of every College course.
            ->assertCanSeeTableRecords([$college, $collegeYear, $bsitFee])
            ->assertCanNotSeeTableRecords([$jhs, $shs])
            ->filterTable('program_id', FeeResource::DEFAULT_LIST)
            ->assertCanSeeTableRecords([$college, $collegeYear])
            ->assertCanNotSeeTableRecords([$bsitFee])
            ->filterTable('program_id', (string) $bsit->id)
            ->assertCanSeeTableRecords([$bsitFee]);
        Livewire::test(ManageCollegeFees::class)
            ->set('activeTab', FeeCategory::OtherSchoolFee->value)
            ->assertCanSeeTableRecords([$everyone]);
        // The Course column beside the fee name: the fee's course, "All courses" for the default list.
        Livewire::test(ManageCollegeFees::class)
            ->set('activeTab', FeeCategory::Miscellaneous->value)
            ->assertTableColumnVisible('program.code')
            ->assertSeeInOrder(['Fee name', 'Course', 'Fee', 'College library', 'All courses', 'BSIT lab', 'BSIT'])
            // Year level subtotal of "All year": BSIT lab + College library (the 1st year ID fee is in its own group).
            ->assertSeeInOrder(['All year', '200.00', '1st Year College', '100.00'])
            ->filterTable('program_id', (string) $bsit->id)
            ->assertTableColumnFormattedStateSet('program.code', 'BSIT', $bsitFee)
            ->searchTable('BSIT')
            ->assertCanSeeTableRecords([$bsitFee]);
        $this->assertArrayHasKey($bsit->id, FeeResource::courseOptions(FeeResource::COLLEGE));
        $this->assertArrayNotHasKey($stem->id, FeeResource::courseOptions(FeeResource::COLLEGE));
        $this->assertArrayNotHasKey((string) $this->level('G7')->id, FeeResource::yearLevelOptions(scope: FeeResource::COLLEGE));

        // BED / SHS page: Preschool to Senior High fees and fees for all departments.
        Livewire::test(ManageBasicEducationFees::class)
            ->set('activeTab', FeeCategory::Miscellaneous->value)
            ->assertCanSeeTableRecords([$jhs])
            ->assertCanNotSeeTableRecords([$college, $collegeYear, $bsitFee])
            ->filterTable('program_id', (string) $stem->id)
            ->assertCanSeeTableRecords([$shs]);
        Livewire::test(ManageBasicEducationFees::class)
            ->set('activeTab', FeeCategory::OtherSchoolFee->value)
            ->assertCanSeeTableRecords([$everyone]);
        $this->assertArrayHasKey($stem->id, FeeResource::courseOptions(FeeResource::BASIC_EDUCATION));
        $this->assertArrayNotHasKey($bsit->id, FeeResource::courseOptions(FeeResource::BASIC_EDUCATION));
        $this->assertArrayNotHasKey((string) $this->level('COL1')->id, FeeResource::yearLevelOptions(scope: FeeResource::BASIC_EDUCATION));
    }

    public function test_a_new_fee_belongs_to_the_page_department(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $data = ['school_year_id' => $this->year->id, 'category' => 'miscellaneous', 'basis' => 'fixed', 'amount' => 500, 'is_active' => true];

        Livewire::test(ManageCollegeFees::class)
            ->callAction('create', data: [...$data, 'name' => 'Energy fee'])
            ->assertHasNoActionErrors();
        $this->assertSame(Department::College, Fee::query()->where('name', 'Energy fee')->sole()->department);

        // BED / SHS: the department (Preschool to Senior High) is chosen.
        Livewire::test(ManageBasicEducationFees::class)
            ->callAction('create', data: [...$data, 'name' => 'Aircon fee'])
            ->assertHasActionErrors(['department' => 'required']);
        Livewire::test(ManageBasicEducationFees::class)
            ->callAction('create', data: [...$data, 'name' => 'Aircon fee', 'department' => Department::Elementary->value])
            ->assertHasNoActionErrors();
        $this->assertSame(Department::Elementary, Fee::query()->where('name', 'Aircon fee')->sole()->department);
    }

    public function test_the_fees_menu_opens_to_the_two_pages(): void
    {
        $this->actingAs($this->userWithRole('accountant'));

        $this->get(FeeResource::getUrl('basic-education'))->assertOk()->assertSee('BED / SHS fees')
            ->assertSeeInOrder(['Fee maintenance', 'Fees', 'College', 'BED / SHS'])
            ->assertSee(FeeResource::getUrl('index'), false)
            ->assertSee('pwc-sidebar-subsection', false);
        $this->get(FeeResource::getUrl())->assertOk()->assertSee('College fees');

        $this->get(route('fees-documents.fee-list', ['scope' => FeeResource::BASIC_EDUCATION]))->assertOk();
    }
}
