<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Pages\DropSubjects;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\SubjectChange;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\TranscriptService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class ChangeOfSubjectsTest extends RegistrarTestCase
{
    private Enrollment $enrollment;

    private \App\Modules\Registrar\Models\Curriculum $bsa;

    private \App\Modules\Registrar\Models\Section $own;

    private \App\Modules\Registrar\Models\Section $bsaSection;

    protected function setUp(): void
    {
        parent::setUp();

        $bsit = $this->program('BSIT', Department::College);
        $bsaProgram = $this->program('BSA', Department::College);
        $it = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $this->bsa = $this->curriculum($this->level('COL2'), TermType::FirstSemester, ['AECC 016'], $bsaProgram);
        Subject::query()->update(['lec_units' => 3, 'lab_units' => 0, 'units' => 3]);
        $this->own = $this->section($this->level('COL1'), 'EIT1A', $bsit);
        $this->bsaSection = $this->section($this->level('COL2'), 'BSA2A', $bsaProgram);

        $student = Student::factory()->create(['curriculum_id' => $it->id]);
        $this->enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit, $this->own);

        // Schedules: own section MWF 5:05-7:05 PM (ITCC) and TTH 5:05 (GECC); BSA section AECC two options.
        $schedule = fn (string $code, int $section, array $days, string $from, string $to) => app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $section, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'component' => 'lec', 'days' => $days, 'time_from' => $from, 'time_to' => $to, 'offering_type' => 'regular',
        ]);
        $schedule('ITCC 001', $this->own->id, ['M', 'W', 'F'], '17:05', '19:05');
        $schedule('GECC 001', $this->own->id, ['T', 'TH'], '17:05', '19:05');
        $schedule('AECC 016', $this->bsaSection->id, ['M', 'W'], '18:00', '19:30');      // clashes with ITCC
    }

    private function aecc(): Subject
    {
        return Subject::query()->where('code', 'AECC 016')->firstOrFail();
    }

    public function test_load_and_maximum_units(): void
    {
        $service = app(ChangeOfSubjectsService::class);
        $this->assertSame(6.0, $service->maxUnits($this->enrollment));
        $this->assertSame(6.0, $service->load($this->enrollment));
    }

    public function test_adding_from_another_course_checks_conflict_overload_and_logs(): void
    {
        $service = app(ChangeOfSubjectsService::class);
        $this->assertArrayHasKey($this->aecc()->id, $service->subjectOptions($this->enrollment, $this->bsa, false));
        $this->assertStringContainsString('BSA2A', $service->sectionOptions($this->enrollment, $this->aecc())[$this->bsaSection->id]);

        // Over the 6-unit maximum: blocked until an overload is approved.
        $this->expectValidation(fn () => $service->add($this->enrollment, $this->aecc(), $this->bsaSection, 'Back subject from BSA'), 'subject_id');
        $service->overrideMaxUnits($this->enrollment, 9, 'OL-2026-001', 'Dean, College of IT', '2026-11-27');
        $this->enrollment->refresh();
        $this->assertSame(9.0, $service->maxUnits($this->enrollment));
        // Schedule clash with ITCC 001 (M-W evenings).
        $this->expectValidation(fn () => $service->add($this->enrollment, $this->aecc(), $this->bsaSection, 'Back subject from BSA'), 'section_id');

        // Move the BSA class to Saturday: now it fits.
        \App\Modules\Registrar\Models\ClassSchedule::query()->where('section_id', $this->bsaSection->id)->update(['days' => ['SAT']]);
        $line = $service->add($this->enrollment, $this->aecc(), $this->bsaSection, 'Back subject from BSA', '2026-11-27');

        $this->assertSame($this->bsaSection->id, $line->section_id);
        $this->assertSame(9.0, $service->load($this->enrollment));
        $log = SubjectChange::query()->sole();
        $this->assertSame(['add', $this->bsaSection->id], [$log->action, $log->section_id]);
    }

    public function test_a_full_class_takes_no_more_students(): void
    {
        $service = app(ChangeOfSubjectsService::class);
        $service->overrideMaxUnits($this->enrollment, 9, null, 'Dean, College of IT', '2026-11-27');
        \App\Modules\Registrar\Models\ClassSchedule::query()->where('section_id', $this->bsaSection->id)->update(['days' => ['SAT']]);

        // One BSA student already takes AECC 016 in BSA2A, which holds one student.
        $bsaStudent = Student::factory()->create(['curriculum_id' => $this->bsa->id]);
        app(EnrollmentService::class)->enroll($bsaStudent, $this->firstSem, $this->level('COL2'), $this->bsa->program, $this->bsaSection);
        $this->bsaSection->update(['capacity' => 1]);
        $this->assertSame(1, $service->classSize($this->firstSem->id, $this->bsaSection->id, $this->aecc()->id));

        $this->expectValidation(fn () => $service->add($this->enrollment->refresh(), $this->aecc(), $this->bsaSection, 'Back subject from BSA'), 'section_id');

        // A seat opens up: the class has room again.
        $this->bsaSection->update(['capacity' => 2]);
        $service->add($this->enrollment, $this->aecc(), $this->bsaSection, 'Back subject from BSA');
        $this->assertSame(2, $service->classSize($this->firstSem->id, $this->bsaSection->id, $this->aecc()->id));

        // Dropped students free their seat.
        $line = $this->enrollment->subjects()->where('subject_id', $this->aecc()->id)->sole();
        $service->drop($this->enrollment, [$line->id], 'dropped', 'Changed mind');
        $this->assertSame(1, $service->classSize($this->firstSem->id, $this->bsaSection->id, $this->aecc()->id));
    }

    public function test_drop_withdraw_remove_and_restore(): void
    {
        $service = app(ChangeOfSubjectsService::class);
        [$itcc, $gecc] = $this->enrollment->subjects()->with('subject')->orderBy('id')->get()->all();

        // W grade: stays on the TOR as W.
        $service->drop($this->enrollment, [$itcc->id], 'withdrawn', 'Stopped attending', '2026-11-27');
        $this->assertSame(SubjectRemark::Withdrawn, $itcc->fresh()->remark);
        $this->assertSame(3.0, $service->load($this->enrollment));

        // Restore, then drop with "Do not record grade": hidden from records.
        $service->restore($itcc->fresh(), 'Approved to continue');
        $this->assertNull($itcc->fresh()->remark);
        $service->drop($this->enrollment, [$itcc->id], 'not_recorded', 'Schedule change');
        $this->assertTrue($itcc->fresh()->hide_on_records);
        $tor = app(TranscriptService::class)->build($this->enrollment->student);
        $codes = collect($tor['terms'])->flatMap(fn ($t) => collect($t['rows'])->pluck('code'))->all();
        $this->assertNotContains('ITCC 001', $codes);

        // Error in enrollment: removed completely, but only without grades.
        app(GradingService::class)->encode($gecc, array_key_first(app(GradingService::class)->periods(Department::College)), $this->collegePercent(2.00));
        $this->expectValidation(fn () => $service->drop($this->enrollment, [$gecc->id], 'dropped', 'Wrong subject', null, true), 'subjects');

        $this->assertSame(['withdraw', 'restore', 'drop'], SubjectChange::query()->orderBy('id')->pluck('action')->all());
        $this->expectValidation(fn () => $service->drop($this->enrollment, [$gecc->id], 'dropped', 'x'), 'reason');
    }

    public function test_pages(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $itcc = $this->enrollment->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'ITCC 001'))->first();

        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])
            ->test(DropSubjects::class)
            ->assertSet('data.enrollment_id', $this->enrollment->id)
            ->assertSee('Maximum units the student can take')
            ->assertCanSeeTableRecords([$itcc])
            ->set('data.remark', 'dropped')
            ->callTableBulkAction('drop', [$itcc], ['reason' => 'Conflict with work schedule'])
            ->assertNotified('1 subject(s) dropped');
        $this->assertSame(SubjectRemark::Dropped, $itcc->fresh()->remark);

        \App\Modules\Registrar\Models\ClassSchedule::query()->where('section_id', $this->bsaSection->id)->update(['days' => ['SAT']]);
        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])
            ->test(AddSubjects::class)
            ->assertSee('List of subjects advised already for this semester')
            ->fillForm(['program_id' => $this->bsa->program_id, 'curriculum_id' => $this->bsa->id])
            ->fillForm(['subject_id' => $this->aecc()->id, 'section_id' => $this->bsaSection->id, 'reason' => 'Back subject from BSA'])
            ->call('add')
            ->assertHasNoFormErrors()
            ->assertNotified('AECC 016 added');
        $this->assertTrue($this->enrollment->subjects()->where('subject_id', $this->aecc()->id)->exists());

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(DropSubjects::getUrl())->assertForbidden();
        $this->get(AddSubjects::getUrl())->assertForbidden();
    }

    private function expectValidation(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail("Expected a {$field} error");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors(), json_encode($e->errors()));
        }
    }
}
