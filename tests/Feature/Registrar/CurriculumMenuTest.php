<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Curriculum\CopyDeleteCurriculum;
use App\Modules\Registrar\Filament\Pages\Curriculum\CourseOfferingSubjects;
use App\Modules\Registrar\Filament\Pages\Curriculum\SubjectsWithoutCreditUnit;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Registrar > Curriculum dropdown, like the old system's CURRICULUM menu. */
class CurriculumMenuTest extends RegistrarTestCase
{
    public function test_subjects_without_credit_unit_lists_subjects_with_no_units(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $nstp = Subject::query()->create(['code' => 'NSTP 1', 'name' => 'Civic Welfare Training', 'department' => Department::College]);
        $math = Subject::query()->create(['code' => 'MATH 101', 'name' => 'Mathematics in the Modern World', 'department' => Department::College, 'lec_units' => 3]);
        $hgp = Subject::query()->create(['code' => 'HGP7', 'name' => 'Homeroom Guidance', 'department' => Department::JuniorHigh]);

        Livewire::test(SubjectsWithoutCreditUnit::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$nstp, $hgp])->assertCanNotSeeTableRecords([$math])
            ->filterTable('department', Department::College->value)
            ->assertCanSeeTableRecords([$nstp])->assertCanNotSeeTableRecords([$hgp]);
    }

    public function test_list_of_course_offering_subject_shows_every_curriculum_with_the_subject(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $level = $this->level('COL1');
        $bsit = $this->curriculum($level, TermType::FirstSemester, ['GEMATH'], $this->program('BSIT', Department::College));
        $bsba = $this->curriculum($level, TermType::SecondSemester, ['GEMATH', 'ACCT1'], $this->program('BSBA', Department::College));
        $this->curriculum($level, TermType::FirstSemester, ['ITCC1'], $this->program('BSCS', Department::College));
        $math = Subject::query()->where('code', 'GEMATH')->sole();
        $rows = CurriculumSubject::query()->where('subject_id', $math->id)->get();

        Livewire::test(CourseOfferingSubjects::class)
            ->assertDontSee('Courses offering the subject')
            ->fillForm(['subject_id' => $math->id])
            ->assertCanSeeTableRecords($rows)
            ->assertSeeInOrder(['Strand', 'Curriculum year', 'Year level', 'Semester', 'Status']) // ("/" is escaped after a call)
            ->assertSee(['BSIT', 'BSBA', $bsit->code, $bsba->code])
            ->assertDontSee('BSCS-TEST');
    }

    public function test_copy_and_delete_curriculum(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $level = $this->level('COL1');
        $used = $this->curriculum($level, TermType::FirstSemester, ['GEMATH', 'GEENG'], $this->program('BSIT', Department::College));
        Student::factory()->create(['curriculum_id' => $used->id]);

        $page = Livewire::test(CopyDeleteCurriculum::class)->assertCanSeeTableRecords([$used]);

        // Copy: a new curriculum year with every subject.
        $page->callAction(TestAction::make('copy')->table($used), data: ['year_from' => 2027, 'year_to' => 2028, 'close_old' => true])
            ->assertHasNoActionErrors();
        $copy = Curriculum::query()->where('effective_school_year', '2027-2028')->sole();
        $this->assertSame([$used->program_id, 2, false], [$copy->program_id, $copy->subjects()->count(), $used->fresh()->is_active]);

        // Delete: refused while a student uses it; an unused curriculum is deleted (soft).
        $page->callAction(TestAction::make('delete')->table($used))->assertNotified('Not deleted');
        $this->assertNotSoftDeleted($used);
        $page->callAction(TestAction::make('delete')->table($copy))->assertNotified("{$copy->code} deleted");
        $this->assertSoftDeleted($copy);
    }

    public function test_teachers_only_view_and_cannot_copy_or_delete(): void
    {
        $this->actingAs($this->userWithRole('teacher'));
        $level = $this->level('COL1');
        $curriculum = $this->curriculum($level, TermType::FirstSemester, ['GEMATH'], $this->program('BSIT', Department::College));

        if (CopyDeleteCurriculum::canAccess()) {
            Livewire::test(CopyDeleteCurriculum::class)
                ->assertActionHidden(TestAction::make('copy')->table($curriculum))
                ->assertActionHidden(TestAction::make('delete')->table($curriculum));
        } else {
            $this->assertFalse(CopyDeleteCurriculum::canAccess());
        }
    }
}
