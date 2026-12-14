<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\TuitionList;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\TuitionListService;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Fee maintenance > Fees > Tuition list: the College tuition per course, regular and evening, as the old printed list. */
class TuitionListTest extends RegistrarTestCase
{
    private function tuition(array $attrs): Fee
    {
        return Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Tuition, 'name' => 'Tuition',
            'basis' => FeeBasis::PerUnit, 'department' => Department::College, ...$attrs]);
    }

    public function test_list_shows_regular_and_evening_tuition_and_edits_a_course(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $bsit->update(['class_schedule' => ClassSchedule::Regular]);
        $evening = $this->program('BSIT - EP', Department::College);
        $evening->update(['class_schedule' => ClassSchedule::Evening]);
        $bsba = $this->program('BSBA FM', Department::College);
        $bsba->update(['major' => 'FINANCIAL MANAGEMENT', 'class_schedule' => ClassSchedule::Regular]);
        $this->tuition(['amount' => 791.03]); // "All courses" College tuition
        $this->tuition(['amount' => 791.03, 'program_id' => $bsit->id]);
        foreach ([1 => 550, 2 => 500, 3 => 450, 4 => 400, 5 => 350] as $y => $amount) {
            $this->tuition(['amount' => $amount, 'program_id' => $evening->id, 'grade_level_id' => $this->level("COL{$y}")->id]);
        }

        $this->actingAs($this->userWithRole('accountant'));
        $this->get(FeeResource::getUrl('tuition-list'))->assertOk();

        Livewire::test(TuitionList::class)
            ->assertSeeInOrder(['LIST OF TUITION FEE FOR', 'Fee Type', 'Compute Per Hr?', 'ALL', '1st Year', '6th Year'])
            ->assertSeeInOrder(['BSBA FM:::FINANCIAL MANAGEMENT', 'Per unit', '791.03', 'BSIT', '791.03', 'BSIT - EP', 'EVENING', '550.00', '500.00', '450.00', '400.00', '350.00'])
            ->set('data.schedule', 'evening')
            ->assertSee('BSIT - EP')
            ->assertDontSee('BSBA FM')
            ->set('data.schedule', 'regular')
            ->assertSee('BSBA FM')
            ->assertDontSee('BSIT - EP');

        $rows = app(TuitionListService::class)->rows($this->year)->keyBy(fn ($r) => $r['program']->code);
        $this->assertTrue($rows['BSBA FM']['default']); // no tuition of its own: the "All courses" rate
        $this->assertSame([1 => 550.0, 2 => 500.0, 3 => 450.0, 4 => 400.0, 5 => 350.0], $rows['BSIT - EP']['years']);

        // Edit: BSIT becomes per year level (its all-years row is removed), BSBA FM gets a total tuition.
        Livewire::test(TuitionList::class)
            ->callAction('editTuition', ['basis' => 'per_unit', 'all' => null, 'y1' => 600, 'y2' => 580, 'y3' => null, 'y4' => null, 'y5' => null], ['program' => $bsit->id])
            ->assertHasNoActionErrors()
            ->callAction('editTuition', ['basis' => 'fixed', 'all' => 38310, 'y1' => null, 'y2' => null, 'y3' => null, 'y4' => null, 'y5' => null], ['program' => $bsba->id])
            ->assertHasNoActionErrors();

        $rows = app(TuitionListService::class)->rows($this->year)->keyBy(fn ($r) => $r['program']->code);
        $this->assertSame([null, [1 => 600.0, 2 => 580.0]], [$rows['BSIT']['all'], $rows['BSIT']['years']]);
        $this->assertSame([FeeBasis::Fixed, 38310.0, false], [$rows['BSBA FM']['basis'], $rows['BSBA FM']['all'], $rows['BSBA FM']['default']]);
        $this->assertSoftDeleted(Fee::query()->withTrashed()->where('program_id', $bsit->id)->whereNull('grade_level_id')->first());

        // Print: the courses with their own tuition, evening only.
        $this->get(route('fees-documents.tuition-list', ['school_year' => $this->year->id, 'schedule' => 'evening']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_only_fee_setup_users_can_edit(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $this->actingAs($this->userWithRole('cashier'));

        if (FeeResource::canAccess()) {
            Livewire::test(TuitionList::class)->assertActionHidden('editTuition', ['program' => $bsit->id]);
        } else {
            $this->get(FeeResource::getUrl('tuition-list'))->assertForbidden();
        }
    }
}
