<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GraduationHonor;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Graduates\CandidatesForGraduation;
use App\Modules\Registrar\Filament\Pages\Graduates\GraduatesManagement;
use App\Modules\Registrar\Filament\Pages\Graduates\SearchGraduateRecords;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Graduation;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/** Registrar > Graduates: Candidates for Graduation, Graduates Management and Search Records. */
class GraduatesTest extends RegistrarTestCase
{
    private Curriculum $curriculum;

    protected function setUp(): void
    {
        parent::setUp();

        // BSIT: IT101 in 1st year, CAP1 and CAP2 in 4th year (the last year level).
        $program = $this->program('BSIT', Department::College);
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101'], $program);
        $this->curriculum($this->level('COL4'), TermType::FirstSemester, ['CAP1', 'CAP2'], $program, $this->curriculum);
    }

    /** A 4th-year BSIT student this semester; $grades: subject code => grade (IT101 is added when given). */
    private function fourthYear(string $lastName, array $grades): Enrollment
    {
        $student = Student::factory()->create(['last_name' => $lastName, 'curriculum_id' => $this->curriculum->id, 'program_id' => $this->curriculum->program_id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL4'), $this->curriculum->program);
        if (array_key_exists('IT101', $grades)) {
            app(EnrollmentService::class)->addSubject($enrollment, Subject::query()->where('code', 'IT101')->sole());
        }
        foreach ($enrollment->subjects()->with('subject')->get() as $line) {
            if (isset($grades[$line->subject->code])) {
                $this->grade($line, $grades[$line->subject->code]);
            }
        }

        return $enrollment;
    }

    private function grade(EnrollmentSubject $line, float $grade): void
    {
        foreach (['prelim', 'midterm', 'final'] as $period) {
            app(GradingService::class)->encode($line->fresh(['enrollment.gradeLevel', 'grades', 'subject']), $period, $this->collegePercent($grade));
        }
    }

    public function test_candidates_for_graduation_lists_last_year_students_by_standing_and_records_graduates(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $ready = $this->fourthYear('READY', ['IT101' => 1.50, 'CAP1' => 1.25, 'CAP2' => 2.00]);
        $candidate = $this->fourthYear('TAKING', ['IT101' => 2.00]); // CAP1, CAP2 being taken
        $deficient = $this->fourthYear('LACKING', ['CAP1' => 1.75]); // IT101 never taken
        $firstYear = app(EnrollmentService::class)->enroll(
            Student::factory()->create(['curriculum_id' => $this->curriculum->id]), $this->firstSem, $this->level('COL1'), $this->curriculum->program);

        $page = Livewire::test(CandidatesForGraduation::class)
            ->assertCanSeeTableRecords([$ready, $candidate])
            ->assertCanNotSeeTableRecords([$deficient, $firstYear])
            ->assertSee(['Ready to graduate', 'Candidate'])
            ->assertActionVisible(TestAction::make('graduate')->table($ready))
            ->assertActionHidden(TestAction::make('graduate')->table($candidate));

        $page->filterTable('show', 'Deficient')->assertCanSeeTableRecords([$deficient])->assertCanNotSeeTableRecords([$ready, $candidate]);

        $page->filterTable('show', 'candidates')
            ->callAction(TestAction::make('graduate')->table($ready), data: [
                'graduated_on' => '2027-04-20', 'honor' => GraduationHonor::CumLaude->value, 'special_order_no' => 'SO-123',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified("{$ready->student->full_name} recorded as a graduate");
        $graduation = Graduation::query()->sole();
        $this->assertSame([$ready->student_id, $this->curriculum->id, '2027-04-20', GraduationHonor::CumLaude, 'SO-123'],
            [$graduation->student_id, $graduation->curriculum_id, $graduation->graduated_on->toDateString(), $graduation->honor, $graduation->special_order_no]);
        $this->assertSame(StudentStatus::Graduated, $ready->student->fresh()->status);

        // Graduated students leave the list.
        Livewire::test(CandidatesForGraduation::class)->assertCanNotSeeTableRecords([$ready])->assertCanSeeTableRecords([$candidate]);
    }

    public function test_graduate_selected_skips_students_who_are_not_ready(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $ready = $this->fourthYear('READY', ['IT101' => 1.50, 'CAP1' => 1.25, 'CAP2' => 2.00]);
        $candidate = $this->fourthYear('TAKING', ['IT101' => 2.00]);

        Livewire::test(CandidatesForGraduation::class)
            ->callTableBulkAction('graduateSelected', [$ready, $candidate], data: ['graduated_on' => '2027-04-20'])
            ->assertNotified('1 recorded as graduates');

        $this->assertSame([$ready->student_id], Graduation::query()->pluck('student_id')->all());
    }

    public function test_graduates_management_edits_revokes_and_adds_graduates(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $enrollment = $this->fourthYear('READY', ['IT101' => 1.50, 'CAP1' => 1.25, 'CAP2' => 2.00]);
        Livewire::test(CandidatesForGraduation::class)->callAction(TestAction::make('graduate')->table($enrollment), data: ['graduated_on' => now()->toDateString()]);
        $graduation = Graduation::query()->sole();

        $page = Livewire::test(GraduatesManagement::class)->assertCanSeeTableRecords([$graduation]);
        $page->callAction(TestAction::make('edit')->table($graduation), data: [
            'graduated_on' => now()->toDateString(), 'honor' => GraduationHonor::MagnaCumLaude->value, 'special_order_no' => 'SO-9',
        ]);
        $this->assertSame([GraduationHonor::MagnaCumLaude, 'SO-9'], [$graduation->fresh()->honor, $graduation->fresh()->special_order_no]);

        $page->callAction(TestAction::make('revoke')->table($graduation), data: ['reason' => 'Wrong student']);
        $this->assertSoftDeleted($graduation);
        $this->assertSame(StudentStatus::Active, $enrollment->student->fresh()->status);

        // A graduate from before this system: the curriculum check is skipped only with remarks.
        $old = Student::factory()->create(['last_name' => 'ALUMNUS']);
        Livewire::test(GraduatesManagement::class)->callAction('addGraduate', data: ['student_id' => $old->id, 'graduated_on' => '2010-03-30', 'skip_check' => true])
            ->assertNotified('Not recorded');
        Livewire::test(GraduatesManagement::class)->callAction('addGraduate', data: ['student_id' => $old->id, 'graduated_on' => '2010-03-30', 'skip_check' => true, 'remarks' => 'Graduated before the system.'])
            ->assertNotified("{$old->full_name} recorded as a graduate");
        $this->assertSame(StudentStatus::Graduated, $old->fresh()->status);

        // Without skipping, a student with subjects left is refused.
        $lacking = $this->fourthYear('LACKING', ['CAP1' => 1.75]);
        Livewire::test(GraduatesManagement::class)->callAction('addGraduate', data: ['student_id' => $lacking->student_id, 'graduated_on' => '2027-04-20'])
            ->assertNotified('Not recorded');
        $this->assertSame(1, Graduation::query()->count());
    }

    public function test_search_records_finds_graduates_of_any_year(): void
    {
        $this->actingAs($this->teacherWithPages('registrar.graduate_records', 'registrar.graduates_management'));
        $old = Graduation::query()->create(['student_id' => Student::factory()->create(['last_name' => 'OLDGRAD'])->id, 'graduated_on' => '2015-04-01']);
        $recent = Graduation::query()->create(['student_id' => Student::factory()->create(['last_name' => 'NEWGRAD'])->id, 'graduated_on' => '2026-04-01', 'special_order_no' => 'SO-77']);

        Livewire::test(SearchGraduateRecords::class)
            ->assertCanSeeTableRecords([$old, $recent])
            ->searchTable('OLDGRAD')->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$recent])
            ->searchTable('SO-77')->assertCanSeeTableRecords([$recent])->assertCanNotSeeTableRecords([$old])
            ->searchTable(null)
            ->filterTable('years', ['from' => 2020, 'to' => 2030])->assertCanSeeTableRecords([$recent])->assertCanNotSeeTableRecords([$old]);

        // Teachers only view: no recording or revoking.
        $this->assertFalse(GraduatesManagement::canRecord());
        Livewire::test(GraduatesManagement::class)->filterTable('year', '2026')
            ->assertActionHidden(TestAction::make('revoke')->table($recent))
            ->assertActionHidden('addGraduate');
    }
}
