<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\SubjectUnitsCreditation;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\SubjectCreditation;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\PrerequisiteService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Registrar > Subject Units Creditation: curriculum subjects credited from studies elsewhere. */
class SubjectUnitsCreditationTest extends RegistrarTestCase
{
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $program = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101', 'IT102'], $program);
        $this->curriculum($this->level('COL1'), TermType::SecondSemester, ['IT103'], $program, $curriculum);
        $this->student = Student::factory()->create(['first_name' => 'Juan', 'middle_name' => null, 'last_name' => 'Cruz', 'suffix' => null,
            'curriculum_id' => $curriculum->id, 'program_id' => $program->id, 'entry_status' => EntryStatus::Transferee, 'last_school' => 'Rizal College']);
    }

    private function row(string $code): CurriculumSubject
    {
        return CurriculumSubject::query()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
    }

    private function checklist(string $code): array
    {
        return collect(app(ChecklistService::class)->build($this->student->fresh())['terms'])->flatMap(fn ($t) => $t['rows'])->firstWhere('code', $code);
    }

    public function test_credits_curriculum_subjects_from_another_school(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::withQueryParams(['student' => $this->student->id])->test(SubjectUnitsCreditation::class)
            ->assertSeeInOrder(['JUAN CRUZ', 'BSIT', 'Transferee', 'Rizal College', 'Curriculum subjects', 'IT101', 'IT102', 'IT103'])
            ->assertCanSeeTableRecords([$this->row('IT101'), $this->row('IT102'), $this->row('IT103')], inOrder: true)
            ->callAction(TestAction::make('credit')->table($this->row('IT101')), ['grade' => 5.00])
            ->assertNotified('Not credited');

        Livewire::withQueryParams(['student' => $this->student->id])->test(SubjectUnitsCreditation::class)
            ->assertActionHidden(TestAction::make('removeCredit')->table($this->row('IT101')))
            ->callAction(TestAction::make('credit')->table($this->row('IT101')), ['taken_code' => 'cs 101', 'taken_title' => 'Programming 1', 'grade' => 1.75, 'units_credited' => 2])
            ->assertHasNoActionErrors()
            ->assertNotified('IT101 credited')
            ->assertSee('Credited from Rizal College (CS 101 Programming 1)');

        $row = $this->checklist('IT101');
        $this->assertSame(ChecklistService::PASSED, $row['status']);
        $this->assertSame(2.0, (float) $row['credit_earned']);
        $this->assertTrue(app(PrerequisiteService::class)->passedSubjectIds($this->student)->contains($this->row('IT101')->subject_id));

        // Credit several at once: the one already credited is skipped.
        Livewire::withQueryParams(['student' => $this->student->id])->test(SubjectUnitsCreditation::class)
            ->callTableBulkAction('creditSelected', [$this->row('IT101'), $this->row('IT102')], ['taken_at' => 'Rizal College'])
            ->assertNotified('1 subject(s) credited');
        $this->assertSame(3.0, (float) $this->checklist('IT102')['credit_earned']);
        $this->assertSame(2, SubjectCreditation::query()->count());

        Livewire::withQueryParams(['student' => $this->student->id])->test(SubjectUnitsCreditation::class)
            ->callAction(TestAction::make('removeCredit')->table($this->row('IT102')))
            ->assertNotified('Credit removed');
        $this->assertSame(ChecklistService::NOT_TAKEN, $this->checklist('IT102')['status']);
        $this->assertSoftDeleted('subject_creditations', ['subject_id' => $this->row('IT102')->subject_id]);
    }

    public function test_viewers_cannot_credit(): void
    {
        $this->actingAs($this->userWithRole('school_head'));

        Livewire::withQueryParams(['student' => $this->student->id])->test(SubjectUnitsCreditation::class)
            ->assertCanSeeTableRecords([$this->row('IT101')])
            ->assertActionHidden(TestAction::make('credit')->table($this->row('IT101')))
            ->assertTableBulkActionHidden('creditSelected');
    }
}
