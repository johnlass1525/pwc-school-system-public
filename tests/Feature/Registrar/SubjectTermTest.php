<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\EditCurriculum;
use App\Modules\Registrar\Filament\Resources\Curricula\RelationManagers\CurriculumSubjectsRelationManager;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Modules\Registrar\Filament\Resources\Enrollments\RelationManagers\SubjectsRelationManager;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\ProspectusService;
use App\Modules\Registrar\Services\ReportCardService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class SubjectTermTest extends RegistrarTestCase
{
    /** BSIT 1st year 1st sem: ITCC 001 in 1st Term, GECC 001 in 2nd Term, NSTP 001 whole semester. */
    private function bsit(): array
    {
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001', 'NSTP 001'], $bsit);
        $line = fn ($code) => $curriculum->subjects()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
        $line('ITCC 001')->update(['term' => SubjectTerm::First]);
        $line('GECC 001')->update(['term' => SubjectTerm::Second]);

        return [$bsit, $curriculum];
    }

    public function test_terms_apply_to_college_semesters_only(): void
    {
        $this->assertTrue(SubjectTerm::appliesTo(Department::College, TermType::FirstSemester));
        $this->assertTrue(SubjectTerm::appliesTo(Department::College, 'second_semester'));
        $this->assertFalse(SubjectTerm::appliesTo(Department::College, TermType::Summer));
        $this->assertFalse(SubjectTerm::appliesTo(Department::SeniorHigh, TermType::FirstSemester));
    }

    public function test_builder_saves_term_for_semester_subjects_but_not_summer(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = Curriculum::query()->create(['program_id' => $bsit->id, 'code' => 'BSIT-X', 'name' => 'BSIT X']);
        $a = Subject::query()->create(['code' => 'A1', 'name' => 'A', 'department' => Department::College, 'lec_units' => 3]);
        $b = Subject::query()->create(['code' => 'B1', 'name' => 'B', 'department' => Department::College, 'lec_units' => 3]);

        $rm = Livewire::test(CurriculumSubjectsRelationManager::class, ['ownerRecord' => $curriculum, 'pageClass' => EditCurriculum::class]);
        $rm->callTableAction('create', data: ['grade_level_id' => $this->level('COL1')->id, 'term_type' => 'first_semester', 'term' => 2, 'subject_id' => $a->id])
            ->assertHasNoTableActionErrors();
        $rm->callTableAction('create', data: ['grade_level_id' => $this->level('COL1')->id, 'term_type' => 'summer', 'term' => 1, 'subject_id' => $b->id])
            ->assertHasNoTableActionErrors();

        $this->assertSame(SubjectTerm::Second, $curriculum->subjects()->where('subject_id', $a->id)->sole()->term);
        $this->assertNull($curriculum->subjects()->where('subject_id', $b->id)->sole()->term);
    }

    public function test_enrollment_copies_terms_and_subjects_can_be_moved(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        [$bsit, $curriculum] = $this->bsit();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);

        $terms = $enrollment->subjects()->with('subject')->get()->mapWithKeys(fn ($s) => [$s->subject->code => $s->term?->value])->all();
        $this->assertSame(['ITCC 001' => 1, 'GECC 001' => 2, 'NSTP 001' => null], $terms);

        $nstp = $enrollment->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'NSTP 001'))->sole();
        Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $enrollment, 'pageClass' => ViewEnrollment::class])
            ->callAction(TestAction::make('setTerm')->table($nstp), data: ['term' => 2])
            ->assertHasNoActionErrors();
        $this->assertSame(SubjectTerm::Second, $nstp->fresh()->term);

        // Grade slip shows the term column.
        $card = app(ReportCardService::class)->build($enrollment->fresh());
        $this->assertTrue($card['showTerm']);
        $this->assertSame('1st Term', collect($card['rows'])->firstWhere('code', 'ITCC 001')['term']);
    }

    public function test_added_subject_takes_its_curriculum_term_unless_chosen(): void
    {
        [$bsit, $curriculum] = $this->bsit();
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);
        $itcc = Subject::query()->where('code', 'ITCC 001')->sole();
        $enrollment->subjects()->where('subject_id', $itcc->id)->delete();
        $extra = Subject::query()->create(['code' => 'EXTRA', 'name' => 'Extra', 'department' => Department::College, 'lec_units' => 3]);

        app(EnrollmentService::class)->addSubject($enrollment, $itcc);
        app(EnrollmentService::class)->addSubject($enrollment, $extra, null, SubjectTerm::Second);

        $this->assertSame(SubjectTerm::First, $enrollment->subjects()->where('subject_id', $itcc->id)->sole()->term);
        $this->assertSame(SubjectTerm::Second, $enrollment->subjects()->where('subject_id', $extra->id)->sole()->term);
    }

    public function test_terms_are_rejected_outside_college_semesters(): void
    {
        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, ['ENG7']);
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->fullYear, $g7);

        $this->expectException(ValidationException::class);
        app(EnrollmentService::class)->setTerm($enrollment->subjects()->sole(), SubjectTerm::First);
    }

    public function test_encode_grades_labels_subjects_with_their_term(): void
    {
        $this->actingAs($user = $this->userWithRole('registrar'));
        [$bsit, $curriculum] = $this->bsit();
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $curriculum->id]), $this->firstSem, $this->level('COL1'), $bsit, $section);
        $this->assignInstructor($user, $section, 'ITCC 001', $this->firstSem);
        $this->assignInstructor($user, $section, 'GECC 001', $this->firstSem);

        $page = Livewire::test(EncodeGrades::class)
            ->fillForm(['level' => 'college', 'term_id' => $this->firstSem->id, 'section_id' => $section->id]);

        // As on the faculty portal, each subject's label carries its term.
        $options = (fn () => $this->subjectOptions((string) $this->data['term_id'], (string) $this->data['section_id']))
            ->call($page->instance());
        $this->assertStringEndsWith('· 1st Term', $options->first(fn ($label) => str_starts_with($label, 'ITCC 001')));
        $this->assertStringEndsWith('· 2nd Term', $options->first(fn ($label) => str_starts_with($label, 'GECC 001')));
        $this->assertCount(2, $options); // NSTP 001 is not assigned to the user
    }

    public function test_prospectus_shows_term_column_only_when_terms_are_set(): void
    {
        [, $curriculum] = $this->bsit();
        $p = app(ProspectusService::class)->build($curriculum);
        $this->assertTrue($p['showTerm']);
        $this->assertSame('2nd Term', collect($p['years'][0]['terms'][0]['subjects'])->firstWhere('code', 'GECC 001')['term']);

        $curriculum->subjects()->update(['term' => null]);
        $this->assertFalse(app(ProspectusService::class)->build($curriculum->fresh())['showTerm']);
    }
}
