<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Pages\OverrideStudentLoad;
use App\Modules\Registrar\Models\LoadOverride;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class OverrideStudentLoadTest extends RegistrarTestCase
{
    private function enrollment(): \App\Modules\Registrar\Models\Enrollment
    {
        $bsit = $this->program('BSIT', Department::College);
        $c = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $this->curriculum($this->level('COL2'), TermType::FirstSemester, ['ITEP 208'], $bsit, $c);
        Subject::query()->update(['lec_units' => 3, 'lab_units' => 0, 'units' => 3]);

        return app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $c->id]), $this->firstSem, $this->level('COL1'), $bsit);
    }

    public function test_override_sets_the_maximum_and_is_logged(): void
    {
        $this->actingAs($registrar = $this->userWithRole('registrar'));
        $e = $this->enrollment();
        $service = app(ChangeOfSubjectsService::class);
        $this->assertSame(6.0, $service->maxUnits($e));

        // Can't go below the current load (6 units) or leave out the approver.
        $this->expectError(fn () => $service->overrideMaxUnits($e, 5, null, 'Dean', '2026-11-27'), 'new_max');
        $this->expectError(fn () => $service->overrideMaxUnits($e, 9, null, ' ', '2026-11-27'), 'approved_by');

        $service->overrideMaxUnits($e, 9, 'OL-001', 'Dean, College of IT', '2026-11-27');
        $this->assertSame(9.0, $service->maxUnits($e->fresh()));
        $log = LoadOverride::query()->sole();
        $this->assertSame(['6.0', '9.0', 'OL-001', $registrar->id], [$log->previous_max, $log->new_max, $log->approval_no, $log->changed_by]);

        // Back to the curriculum maximum.
        $service->overrideMaxUnits($e->fresh(), null, null, 'Dean', '2026-11-28');
        $this->assertNull($e->fresh()->max_units);
        $this->assertSame(6.0, $service->maxUnits($e->fresh()));
    }

    public function test_page_overloads_then_add_subjects_allows_more(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $e = $this->enrollment();
        $itep = Subject::query()->where('code', 'ITEP 208')->value('id');

        // Add subjects first refuses: over the maximum.
        Livewire::withQueryParams(['enrollment' => $e->id])->test(AddSubjects::class)
            ->fillForm(['subject_id' => $itep, 'reason' => 'Advance subject'])
            ->assertSee('Approve an overload on Override student load first')
            ->call('add')
            ->assertHasFormErrors(['subject_id']);

        Livewire::withQueryParams(['enrollment' => $e->id])->test(OverrideStudentLoad::class)
            ->assertSee('Total maximum units allowed in this term: 6.0')
            ->fillForm(['new_max' => 9, 'approval_no' => 'OL-002', 'approved_by' => 'Dean'])
            ->call('overload')
            ->assertHasNoFormErrors()
            ->assertNotified('Maximum set to 9.0 units for '.$this->firstSem->name)
            ->assertCanSeeTableRecords(LoadOverride::query()->get());

        Livewire::withQueryParams(['enrollment' => $e->id])->test(AddSubjects::class)
            ->fillForm(['subject_id' => $itep, 'reason' => 'Advance subject'])
            ->call('add')
            ->assertHasNoFormErrors()
            ->assertNotified('ITEP 208 added');

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(OverrideStudentLoad::getUrl())->assertForbidden();
    }

    private function expectError(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail("Expected a {$field} error");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }
}
