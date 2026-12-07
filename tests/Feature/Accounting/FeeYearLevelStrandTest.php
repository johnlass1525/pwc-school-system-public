<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageBasicEducationFees;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Models\Program;
use Database\Seeders\TuitionFees20262027Seeder;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Fees page: Senior High year levels are per strand ("Grade 11 - Tech Pro"), not just "Grade 11". */
class FeeYearLevelStrandTest extends RegistrarTestCase
{
    public function test_year_level_dropdown_is_per_strand_for_senior_high(): void
    {
        $this->actingAs($this->userWithRole('accountant'));
        $academics = Program::query()->where('code', 'ACADEMICS')->sole();
        $techPro = Program::query()->where('code', 'TECH PRO')->sole();
        $g11 = $this->level('G11')->id;

        $options = FeeResource::yearLevelOptions();
        $this->assertSame('Grade 11 - Academics', $options["{$g11}-{$academics->id}"]);
        $this->assertSame('Grade 12 - Tech Pro', $options[$this->level('G12')->id.'-'.$techPro->id]);
        $this->assertArrayNotHasKey((string) $g11, $options);
        $this->assertSame('Grade 7', $options[(string) $this->level('G7')->id]);

        $this->seed(TuitionFees20262027Seeder::class);
        $tech = Fee::query()->where('program_id', $techPro->id)->where('grade_level_id', $g11)->get();
        $this->assertCount(2, $tech); // regular and (Public)

        Livewire::test(ManageBasicEducationFees::class)
            ->set('activeTab', FeeCategory::Tuition->value)
            ->filterTable('grade_level_id', "{$g11}-{$techPro->id}")
            ->assertCanSeeTableRecords($tech)
            ->assertCanNotSeeTableRecords(Fee::query()->where('program_id', $academics->id)->get())
            ->assertSee('Fees of Grade 11 - Tech Pro')
            // A new fee takes the grade level and the strand.
            ->callAction('create', data: ['name' => 'Workshop fee', 'amount' => 300])
            ->assertHasNoActionErrors();

        $fee = Fee::query()->where('name', 'Workshop fee')->sole();
        $this->assertSame([$g11, $techPro->id], [$fee->grade_level_id, $fee->program_id]);
    }
}
