<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;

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

    public function test_block_enrollment_loads_only_subjects_scheduled_in_the_section(): void
    {
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $this->curriculum->program);
        $this->schedule($section, 'ITCC 001');
        $this->schedule($section, 'GECC 001', '09:00', '10:00');

        $service = app(EnrollmentService::class);
        $enrollment = $service->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $this->curriculum->program, $section);

        $this->assertSame(['GECC 001', 'ITCC 001'], $this->codes($enrollment->subjects()->with('subject')->get()));
        $this->assertSame(['NSTP 001'], $service->unscheduledSubjects());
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
}
