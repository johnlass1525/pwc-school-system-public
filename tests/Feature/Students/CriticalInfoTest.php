<?php

namespace Tests\Feature\Students;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Models\Grade;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\Regularity;
use App\Modules\Students\Filament\Pages\ChangeCriticalInfo;
use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\EditStudent;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentRecordChange;
use App\Modules\Students\Services\CriticalInfoService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class CriticalInfoTest extends RegistrarTestCase
{
    private function service(): CriticalInfoService
    {
        return app(CriticalInfoService::class);
    }

    private function rejects(callable $call, string $field, string $contains): void
    {
        try {
            $call();
            $this->fail("Expected a {$field} error");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
            $this->assertStringContainsString($contains, $e->errors()[$field][0]);
        }
    }

    public function test_student_id_change_is_validated_and_logged_with_reason(): void
    {
        $this->actingAs($registrar = $this->userWithRole('registrar'));
        $a = Student::factory()->create(['student_no' => '26-1111-111']);
        Student::factory()->create(['student_no' => '26-2222-222']);

        $this->rejects(fn () => $this->service()->changeStudentNo($a, '26-2222-222', 'Wrong number issued'), 'student_no', 'already used');
        $this->rejects(fn () => $this->service()->changeStudentNo($a, 'bad id!', 'Wrong number issued'), 'student_no', 'letters, numbers');
        $this->rejects(fn () => $this->service()->changeStudentNo($a, '26-3333-333', 'x'), 'reason', 'reason');

        $this->service()->changeStudentNo($a, '26-3333-333', 'Wrong number issued at registration');

        $this->assertSame('26-3333-333', $a->fresh()->student_no);
        $log = StudentRecordChange::query()->sole();
        $this->assertSame(['student_no', ['student_no' => '26-1111-111'], ['student_no' => '26-3333-333'], $registrar->id],
            [$log->operation, $log->old_values, $log->new_values, $log->changed_by]);
    }

    public function test_entry_status_entry_info_and_regularity(): void
    {
        $s = Student::factory()->create();

        $this->service()->changeEntryStatus($s, EntryStatus::Transferee, 'Came from another college');
        $this->service()->changeEntryInfo($s, ['admitted_on' => '2026-06-15', 'entry_term_id' => $this->firstSem->id, 'last_school' => 'Davao City High', 'last_school_year' => '2025-2026'], 'Per submitted Form 138');
        $this->service()->changeRegularity($s, Regularity::Irregular, 'Has back subjects');
        $this->rejects(fn () => $this->service()->changeRegularity($s->fresh(), Regularity::Irregular, 'Same again'), 'reason', 'Nothing changed');

        $s->refresh();
        $this->assertSame([EntryStatus::Transferee, Regularity::Irregular, 'Davao City High', $this->firstSem->id],
            [$s->entry_status, $s->regularity, $s->last_school, $s->entry_term_id]);
        $this->assertSame(3, $s->recordChanges()->count());
    }

    public function test_year_level_must_fit_the_course(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $s = Student::factory()->create(['program_id' => $bsit->id]);

        $this->rejects(fn () => $this->service()->changeYearLevel($s, $this->level('G7'), 'Wrong level'), 'grade_level_id', 'Change the course first');
        $this->service()->changeYearLevel($s, $this->level('COL2'), 'Credited first year subjects');
        $this->assertSame($this->level('COL2')->id, $s->fresh()->grade_level_id);
    }

    public function test_course_change_can_correct_an_enrollment_without_grades(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $bsba = $this->program('BSBA', Department::College);
        $c1 = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $c2 = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['BACC 001'], $bsba);
        $s = Student::factory()->create(['curriculum_id' => $c1->id]);
        $enrollment = app(EnrollmentService::class)->enroll($s, $this->firstSem, $this->level('COL1'), $bsit);

        $this->service()->changeCourse($s->fresh(), $c2, 'Shifted per approved shifting form', $enrollment);

        $s->refresh();
        $this->assertSame([$bsba->id, $c2->id], [$s->program_id, $s->curriculum_id]);
        $this->assertSame([$bsba->id, $c2->id], [$enrollment->fresh()->program_id, $enrollment->fresh()->curriculum_id]);
        $log = $s->recordChanges()->first();
        $this->assertSame($this->firstSem->name, $log->new_values['enrollment']);
    }

    public function test_current_semester_with_grades_can_be_corrected_and_its_tuition_follows_the_new_course(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $evening = $this->program('BSIT - EP', Department::College);
        $c1 = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $c2 = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 002'], $evening);
        foreach ([[$bsit, 791.03], [$evening, 550]] as [$program, $rate]) {
            Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::Tuition,
                'name' => 'Tuition', 'basis' => FeeBasis::PerUnit, 'amount' => $rate, 'department' => Department::College, 'program_id' => $program->id]);
        }
        $s = Student::factory()->create(['curriculum_id' => $c1->id]);
        $enrollment = app(EnrollmentService::class)->enroll($s, $this->firstSem, $this->level('COL1'), $bsit);
        Grade::query()->create(['enrollment_subject_id' => $enrollment->subjects()->first()->id, 'period' => 'prelim', 'grade' => 1.5]);
        $tuition = fn () => collect(app(AssessmentService::class)->compute($enrollment->fresh())['lines'])
            ->firstWhere('category', FeeCategory::Tuition)['description'];
        $this->assertStringContainsString('791.03', $tuition());

        // The form offers the current semester even with grades.
        $this->actingAs($this->userWithRole('registrar'));
        Livewire::test(ChangeCriticalInfo::class)
            ->fillForm(['student_id' => $s->id])
            ->mountAction('changeCourse')
            ->assertFormFieldExists('enrollment_id', fn ($field) => array_key_exists($enrollment->id, $field->getOptions()));

        $this->service()->changeCourse($s->fresh(), $c2, 'Moved to the evening program', $enrollment);
        $this->assertSame([$evening->id, $c2->id], [$enrollment->fresh()->program_id, $enrollment->fresh()->curriculum_id]);
        $this->assertSame(1, $enrollment->subjects()->whereHas('grades')->count()); // grades and subjects kept
        $this->assertStringContainsString('550.00', $tuition());

        // A past semester with grades stays locked.
        $this->firstSem->update(['is_current' => false]);
        $this->rejects(fn () => $this->service()->changeCourse($s->fresh(), $c1, 'Back to regular', $enrollment), 'enrollment_id', 'past semester');
    }

    public function test_enrolling_updates_year_level_and_the_enroll_form_starts_from_the_record(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $c = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $s = Student::factory()->create(['curriculum_id' => $c->id, 'grade_level_id' => $this->level('COL1')->id, 'regularity' => Regularity::Irregular]);

        $this->actingAs($this->userWithRole('registrar'));
        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $s->id])
            ->assertSchemaStateSet(['grade_level_id' => $this->level('COL1')->id, 'load_type' => LoadType::Irregular, 'program_id' => $bsit->id]);

        $other = Student::factory()->create();
        app(EnrollmentService::class)->enroll($other, $this->fullYear, $this->level('G3'));
        $this->assertSame($this->level('G3')->id, $other->fresh()->grade_level_id);
    }

    public function test_page_changes_the_record_and_shows_history(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $s = Student::factory()->create(['student_no' => '26-1000-001']);

        Livewire::test(ChangeCriticalInfo::class)
            ->fillForm(['student_id' => $s->id])
            ->assertSee('Current school record')
            ->assertSee('Change Student ID')
            ->assertSee("Manage Student's Regularity Status")
            ->callAction('changeEntryStatus', ['entry_status' => 'returnee', 'reason' => 'Stopped one year, back now'])
            ->assertNotified('Entry status changed')
            ->callAction('changeStudentNo', ['student_no' => '26-1000-002', 'reason' => 'Duplicate ID corrected'])
            ->assertNotified('Student ID changed')
            ->assertCanSeeTableRecords(StudentRecordChange::query()->get());

        $s->refresh();
        $this->assertSame(['26-1000-002', EntryStatus::Returnee], [$s->student_no, $s->entry_status]);

        // Opened from the profile with ?student=
        $this->get(ChangeCriticalInfo::getUrl(['student' => $s->id]))->assertOk()->assertSee('26-1000-002');
    }

    public function test_registration_saves_admission_details_and_edit_cannot_change_course(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $c = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);

        Livewire::test(CreateStudent::class)
            ->fillForm([
                'last_name' => 'Reyes', 'first_name' => 'Ana', 'sex' => 'female',
                'program_id' => $bsit->id, 'curriculum_id' => $c->id,
                'entry_status' => 'transferee', 'regularity' => 'irregular', 'grade_level_id' => $this->level('COL2')->id,
                'last_school' => 'USEP', 'previous_course' => 'BSCS',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $s = Student::query()->where('last_name', 'Reyes')->sole();
        $this->assertSame([EntryStatus::Transferee, Regularity::Irregular, 'USEP', 'BSCS', $this->level('COL2')->id],
            [$s->entry_status, $s->regularity, $s->last_school, $s->previous_course, $s->grade_level_id]);

        // The normal edit page can't change the course any more.
        Livewire::test(EditStudent::class, ['record' => $s->getRouteKey()])
            ->assertFormFieldDisabled('program_id')
            ->assertFormFieldDisabled('curriculum_id')
            ->fillForm(['first_name' => 'Anna'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([$bsit->id, $c->id, 'Anna'], [$s->fresh()->program_id, $s->fresh()->curriculum_id, $s->fresh()->first_name]);
    }

    public function test_menu_and_access(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $html = $this->get('/admin')->assertOk()->getContent();
        foreach (['Admission', 'Registration', "Change Student&#039;s Critical Information"] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
        $this->get(StudentResource::getUrl('create'))->assertOk()->assertSee('Registration');
        $this->get(ChangeCriticalInfo::getUrl())->assertOk();

    }

    public function test_teachers_cannot_change_the_school_record(): void
    {
        // Teachers can view students but not change the school record.
        $this->actingAs($this->userWithRole('teacher'));
        $this->get(ChangeCriticalInfo::getUrl())->assertForbidden();
        $this->get('/admin')->assertDontSee("Change Student's Critical Information");
    }
}
