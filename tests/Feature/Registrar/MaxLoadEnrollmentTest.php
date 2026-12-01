<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Enrollment stays within the maximum load (the curriculum's block units for the year level and semester). */
class MaxLoadEnrollmentTest extends RegistrarTestCase
{
    public function test_irregular_enrollment_over_the_maximum_load_is_refused(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT 101', 'IT 102'], $bsit); // 6 units
        $this->curriculum($this->level('COL2'), TermType::FirstSemester, ['IT 201'], $bsit, $curriculum);
        $id = fn (string $code) => Subject::query()->where('code', $code)->value('id');
        $service = app(EnrollmentService::class);
        $this->assertSame(6.0, $service->maxLoad($this->level('COL1'), $this->firstSem, $curriculum));

        $student = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);
        try {
            $service->enroll($student, $this->firstSem, $this->level('COL1'), $bsit, null, $curriculum, [$id('IT 101'), $id('IT 102'), $id('IT 201')]);
            $this->fail('Enrolled over the maximum load.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('9 units, over the maximum of 6 units', $e->errors()['subject_ids'][0]);
        }

        // Within the maximum: enrolled.
        $enrollment = $service->enroll($student, $this->firstSem, $this->level('COL1'), $bsit, null, $curriculum, [$id('IT 101'), $id('IT 201')]);
        $this->assertSame(2, $enrollment->subjects()->count());

        // The form shows the load against the maximum.
        $other = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);
        Livewire::test(CreateEnrollment::class)
            ->fillForm(['student_id' => $other->id, 'term_id' => $this->firstSem->id, 'grade_level_id' => $this->level('COL1')->id,
                'program_id' => $bsit->id, 'curriculum_id' => $curriculum->id, 'load_type' => 'irregular',
                'subject_ids' => [(string) $id('IT 101'), (string) $id('IT 102'), (string) $id('IT 201')]])
            ->assertSee('9.0 units of the maximum 6.0 units')
            ->assertSee('over the maximum load')
            ->call('create')
            ->assertHasFormErrors(['subject_ids']);
    }
}
