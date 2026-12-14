<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Senior High / College enroll and add only subjects that have a class schedule (a section) this semester. */
class ScheduledSubjectsTest extends RegistrarTestCase
{
    private Curriculum $curriculum;

    protected function setUp(): void
    {
        parent::setUp();
        config(['curriculum.subjects_require_schedule' => true]);
        $this->actingAs($this->userWithRole('registrar'));
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001', 'NSTP 001'], $this->program('BSIT', Department::College));
    }

    private function schedule(Section $section, string $code, string $from = '08:00', string $to = '09:00'): void
    {
        ClassSchedule::query()->create([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $this->curriculum->id, 'component' => 'lec', 'days' => ['M', 'W'], 'time_from' => $from, 'time_to' => $to,
        ]);
    }

    private function codes(iterable $subjects): array
    {
        return collect($subjects)->map(fn ($s) => $s->subject->code)->sort()->values()->all();
    }

    public function test_block_enrollment_is_refused_until_every_subject_has_a_schedule(): void
    {
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $this->curriculum->program);
        $this->schedule($section, 'ITCC 001');
        $this->schedule($section, 'GECC 001', '09:00', '10:00');
        $student = Student::factory()->create();
        $service = app(EnrollmentService::class);

        // NSTP 001 has no schedule in the section yet: not enrolled, and nothing is saved.
        try {
            $service->enroll($student, $this->firstSem, $this->level('COL1'), $this->curriculum->program, $section);
            $this->fail('Enrolled with a subject that has no schedule.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('NSTP 001', $e->errors()['section_id'][0]);
        }
        $this->assertFalse(Enrollment::query()->where('student_id', $student->id)->exists());

        $this->schedule($section, 'NSTP 001', '10:00', '11:00');
        $enrollment = $service->enroll($student, $this->firstSem, $this->level('COL1'), $this->curriculum->program, $section);
        $this->assertSame(['GECC 001', 'ITCC 001', 'NSTP 001'], $this->codes($enrollment->subjects()->with('subject')->get()));
        $this->assertSame([], $service->unscheduledSubjects());
    }

    public function test_block_enrollment_is_refused_when_the_section_has_no_schedule(): void
    {
        $section = $this->section($this->level('COL1'), 'BSIT 1-B', $this->curriculum->program);

        $this->expectException(ValidationException::class);
        app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $this->curriculum->program, $section);
    }

    public function test_irregular_offer_lists_only_scheduled_subjects(): void
    {
        // Irregular students take what non-block sections offer.
        $irregular = tap($this->section($this->level('COL1'), 'BSIT IRREG', $this->curriculum->program))->update(['is_block' => false]);
        $this->schedule($irregular, 'ITCC 001');
        $student = Student::factory()->create();
        $service = app(EnrollmentService::class);

        $offer = $service->offerableSubjects($student, $this->curriculum, $this->firstSem, $this->level('COL1'));
        $this->assertSame(['ITCC 001'], $this->codes($offer->pluck('line')));

        $nstp = Subject::query()->where('code', 'NSTP 001')->value('id');
        $this->expectException(ValidationException::class);
        $service->enroll($student, $this->firstSem, $this->level('COL1'), $this->curriculum->program, null, null, [$nstp]);
    }

    public function test_add_subjects_lists_only_scheduled_subjects_and_needs_a_section_that_offers_it(): void
    {
        // Non-block sections: the irregular student's own and another offering more subjects.
        $own = tap($this->section($this->level('COL1'), 'BSIT 1-A', $this->curriculum->program))->update(['is_block' => false]);
        $other = tap($this->section($this->level('COL1'), 'BSIT 1-B', $this->curriculum->program))->update(['is_block' => false]);
        $this->schedule($own, 'ITCC 001');
        $this->schedule($other, 'GECC 001', '10:00', '11:00');

        $service = app(EnrollmentService::class);
        $itcc = Subject::query()->where('code', 'ITCC 001')->value('id');
        $enrollment = $service->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $this->curriculum->program, $own, null, [$itcc]);
        $changes = app(ChangeOfSubjectsService::class);

        // NSTP 001 has no schedule anywhere, so it is not offered.
        $options = $changes->subjectOptions($enrollment, $this->curriculum, false);
        $this->assertSame(['GECC 001'], Subject::query()->whereIn('id', array_keys($options))->pluck('code')->all());
        $this->assertSame(['GECC 001'], Subject::query()->whereIn('id', array_keys($changes->subjectOptions($enrollment, null, true)))->pluck('code')->all());

        // GECC 001 is only in BSIT 1-B: the student's own section won't do.
        $gecc = Subject::query()->where('code', 'GECC 001')->firstOrFail();
        $this->assertTrue($changes->needsScheduledSection($enrollment, $gecc, null));
        try {
            $changes->add($enrollment, $gecc, null, 'Back subject');
            $this->fail('Added without a section that offers it.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('section_id', $e->errors());
        }

        $line = $changes->add($enrollment, $gecc, $other, 'Back subject');
        $this->assertSame($other->id, $line->section_id);
    }

    public function test_advising_chooses_the_section_of_each_subject_on_a_popup(): void
    {
        $a = $this->section($this->level('COL1'), 'BSIT 1-A', $this->curriculum->program);
        $b = $this->section($this->level('COL1'), 'BSIT 1-B', $this->curriculum->program, capacity: 1);
        $this->schedule($a, 'ITCC 001', '08:00', '09:00');
        $this->schedule($a, 'GECC 001', '08:00', '09:00'); // clashes with ITCC 001 in BSIT 1-A
        $this->schedule($b, 'GECC 001', '10:00', '11:00');
        $itcc = Subject::query()->where('code', 'ITCC 001')->value('id');
        $gecc = Subject::query()->where('code', 'GECC 001')->value('id');
        $student = Student::factory()->create(['curriculum_id' => $this->curriculum->id, 'program_id' => $this->curriculum->program_id]);

        $page = Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $student->id, 'term_id' => $this->firstSem->id, 'grade_level_id' => $this->level('COL1')->id,
                'program_id' => $this->curriculum->program_id, 'curriculum_id' => $this->curriculum->id, 'load_type' => 'irregular'])
            ->assertSchemaStateSet(['subject_ids' => []]) // nothing pre-ticked: each subject is chosen with its section
            ->assertSee('ITCC 001')
            ->assertSee('2 sections offer it');

        // A subject without its section can't be enrolled.
        $page->fillForm(['subject_ids' => [(string) $itcc]])->call('create')->assertHasFormErrors(['subject_ids']);
        $this->assertSame(0, Enrollment::query()->count());

        // The popup lists the sections that schedule the subject; one clashing with a chosen class can't be picked.
        $page->callAction('chooseSection', ['section_id' => $a->id], ['subject' => $itcc])->assertHasNoActionErrors()
            ->callAction('chooseSection', ['section_id' => $a->id], ['subject' => $gecc])->assertHasActionErrors(['section_id'])
            ->setActionData(['section_id' => $b->id])->callMountedAction()->assertHasNoActionErrors()
            ->assertSee('M-W 10:00 AM - 11:00 AM');

        // NSTP 001 has no section: not offered.
        $page->assertDontSee('NSTP 001');

        $page->call('create')->assertHasNoFormErrors();
        $enrollment = Enrollment::query()->sole();
        $this->assertSame([$itcc => $a->id, $gecc => $b->id], $enrollment->subjects()->pluck('section_id', 'subject_id')->map(fn ($id) => (int) $id)->all());

        // BSIT 1-B is now full for GECC 001 (capacity 1): the next student can't take it there.
        try {
            app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $this->curriculum->program, null, $this->curriculum, [$gecc], [$gecc => $b->id]);
            $this->fail('Enrolled in a full class.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('is full', $e->errors()['subject_ids'][0]);
        }
    }

    public function test_add_subjects_chooses_the_section_on_a_popup(): void
    {
        $own = tap($this->section($this->level('COL1'), 'BSIT 1-A', $this->curriculum->program))->update(['is_block' => false]);
        $clashing = $this->section($this->level('COL1'), 'BSIT 1-B', $this->curriculum->program);
        $free = $this->section($this->level('COL1'), 'BSIT 1-C', $this->curriculum->program);
        $this->schedule($own, 'ITCC 001', '08:00', '09:00');
        $this->schedule($clashing, 'GECC 001', '08:00', '09:00');
        $this->schedule($free, 'GECC 001', '10:00', '11:00');
        $itcc = Subject::query()->where('code', 'ITCC 001')->value('id');
        $gecc = Subject::query()->where('code', 'GECC 001')->value('id');
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $this->curriculum->program, $own, null, [$itcc]);

        Livewire::withQueryParams(['enrollment' => $enrollment->id])->test(AddSubjects::class)
            ->assertSee('GECC 001')
            ->assertSee('2 sections')
            ->assertDontSee('NSTP 001') // no section offers it
            // A section clashing with the student's ITCC 001 can't be picked; another one can.
            ->callAction('chooseSection', ['section_id' => $clashing->id], ['subject' => $gecc])->assertHasActionErrors(['section_id'])
            ->setActionData(['section_id' => $free->id])->callMountedAction()->assertHasNoActionErrors()
            ->assertSet('data.subject_id', $gecc)
            ->assertSet('data.section_id', $free->id)
            ->assertSee('M-W 10:00 AM - 11:00 AM')
            ->fillForm(['reason' => 'Back subject'])
            ->call('add')
            ->assertHasNoFormErrors()
            ->assertNotified('GECC 001 added');

        $this->assertSame($free->id, (int) $enrollment->subjects()->where('subject_id', $gecc)->value('section_id'));
    }
}
