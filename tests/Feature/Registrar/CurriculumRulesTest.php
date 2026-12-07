<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\SubjectEquivalent;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\PrerequisiteService;
use App\Modules\Registrar\Services\ProspectusService;
use App\Modules\Registrar\Services\SubjectEquivalenceService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;

/** Year standing, co-requisites and subject equivalents on top of prerequisites. */
class CurriculumRulesTest extends RegistrarTestCase
{
    private Program $bsit;

    private Curriculum $curriculum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bsit = $this->program('BSIT', Department::College);
        $this->curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'ITCC 001L', 'GECC 001', 'ITPR 001'], $this->bsit);
    }

    private function line(string $code): CurriculumSubject
    {
        return $this->curriculum->subjects()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
    }

    private function subject(string $code): Subject
    {
        return Subject::query()->where('code', $code)->sole();
    }

    private function student(): Student
    {
        return Student::factory()->create(['program_id' => $this->bsit->id, 'curriculum_id' => $this->curriculum->id]);
    }

    /** @return array<int, string> subject codes on the load */
    private function codes(Enrollment $enrollment): array
    {
        return $enrollment->subjects()->with('subject')->get()->pluck('subject.code')->sort()->values()->all();
    }

    public function test_year_standing_keeps_a_subject_off_a_lower_year_load(): void
    {
        // ITPR 001 (practicum) needs 3rd year standing, though it sits in this test curriculum's 1st year.
        $this->line('ITPR 001')->update(['standing_grade_level_id' => $this->level('COL3')->id]);

        $service = app(EnrollmentService::class);
        $enrollment = $service->enroll($this->student(), $this->firstSem, $this->level('COL1'), $this->bsit);

        $this->assertNotContains('ITPR 001', $this->codes($enrollment));
        $this->assertSame('3rd Year College standing', $service->skippedSubjects()['ITPR 001'] ?? null);

        // Added afterwards only with an override reason.
        $this->expectValidation(fn () => $service->addSubject($enrollment, $this->subject('ITPR 001')), 'prerequisite_override');
        $service->addSubject($enrollment, $this->subject('ITPR 001'), 'Dean approved: returning 3rd year student');
        $this->assertContains('ITPR 001', $this->codes($enrollment));

        $this->assertStringContainsString('3rd Year College standing', app(ProspectusService::class)->build($this->curriculum)['years'][0]['terms'][0]['subjects'][3]['prerequisites']);
    }

    public function test_corequisites_are_taken_together(): void
    {
        // The laboratory goes with its lecture; the lecture needs a prerequisite this student hasn't passed.
        $this->line('ITCC 001L')->corequisites()->attach($this->subject('ITCC 001')->id);
        $this->curriculum($this->level('COL1'), TermType::SecondSemester, ['ITBC 000'], $this->bsit, $this->curriculum);
        $this->line('ITCC 001')->prerequisites()->attach($this->subject('ITBC 000')->id);

        $service = app(EnrollmentService::class);
        $enrollment = $service->enroll($this->student(), $this->firstSem, $this->level('COL1'), $this->bsit);

        // Lecture left out for its prerequisite, so the laboratory goes too.
        $this->assertSame(['GECC 001', 'ITPR 001'], $this->codes($enrollment));
        $this->assertSame('co-requisite ITCC 001', $service->skippedSubjects()['ITCC 001L']);

        // Irregular: the laboratory alone is refused; with its lecture (and the lecture's prerequisite passed) it's fine.
        $this->line('ITCC 001')->prerequisites()->detach();
        $irregular = $this->student();
        $this->expectValidation(fn () => $service->enroll($irregular, $this->firstSem, $this->level('COL1'), $this->bsit, null, null, [$this->subject('ITCC 001L')->id]), 'subject_ids');
        $ok = $service->enroll($irregular, $this->firstSem, $this->level('COL1'), $this->bsit, null, null,
            [$this->subject('ITCC 001L')->id, $this->subject('ITCC 001')->id]);
        $this->assertSame(['ITCC 001', 'ITCC 001L'], $this->codes($ok));
    }

    public function test_a_passed_equivalent_counts_as_passed(): void
    {
        // Old-curriculum subject IT 101 is equivalent to ITCC 001, the prerequisite of ITCC 002.
        $old = Subject::query()->create(['code' => 'IT 101', 'name' => 'Intro to Computing (old)', 'department' => Department::College, 'units' => 3]);
        $this->curriculum($this->level('COL1'), TermType::SecondSemester, ['ITCC 002'], $this->bsit, $this->curriculum);
        $this->curriculum->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'ITCC 002'))->sole()
            ->prerequisites()->attach($this->subject('ITCC 001')->id);

        app(SubjectEquivalenceService::class)->sync($old, [$this->subject('ITCC 001')->id], 'Curriculum revision 2020');
        $this->assertSame(2, SubjectEquivalent::query()->count(), 'Stored both ways');
        $this->assertSame(['IT 101'], $this->subject('ITCC 001')->equivalents()->pluck('code')->all());
        $this->assertTrue(SubjectEquivalent::query()->first()->audits()->exists());

        // The student passed IT 101 under the old curriculum (taken outside the current one).
        $student = $this->student();
        $past = Enrollment::query()->create(['student_id' => $student->id, 'term_id' => $this->fullYear->id, 'grade_level_id' => $this->level('COL1')->id,
            'program_id' => $this->bsit->id, 'status' => 'completed', 'enrolled_at' => now()]);
        $line = $past->subjects()->create(['subject_id' => $old->id]);
        foreach (['prelim', 'midterm', 'final'] as $period) {
            app(GradingService::class)->encode($line, $period, $this->collegePercent(1.75));
        }

        $prerequisites = app(PrerequisiteService::class);
        $passed = $prerequisites->passedSubjectIds($student);
        $this->assertTrue($passed->contains($this->subject('ITCC 001')->id));
        $itcc002 = $this->curriculum->subjects()->with(['prerequisites', 'corequisites', 'standingLevel'])->whereHas('subject', fn ($q) => $q->where('code', 'ITCC 002'))->sole();
        $this->assertSame([], $prerequisites->missing($student, $itcc002, $passed));

        // The checklist shows ITCC 001 as passed, taken as IT 101.
        $row = collect(app(ChecklistService::class)->build($student)['terms'][0]['rows'])->firstWhere('code', 'ITCC 001');
        $this->assertSame([ChecklistService::PASSED, 'IT 101 Intro to Computing (old)'], [$row['status'], $row['taken_as']]);

        // Removing the equivalence removes both directions.
        app(SubjectEquivalenceService::class)->sync($old, []);
        $this->assertSame(0, SubjectEquivalent::query()->count());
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
