<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Database\Seeders\BasicEducationCurriculaSeeder;

/** The school's Pre-Nursery to Grade 10 curriculum lists, loaded as Preschool, Elementary and Junior High curricula. */
class BasicEducationCurriculaSeederTest extends RegistrarTestCase
{
    public function test_loads_three_curricula_with_every_grade_level_and_runs_again_safely(): void
    {
        $this->seed(BasicEducationCurriculaSeeder::class);
        $this->seed(BasicEducationCurriculaSeeder::class);

        $curricula = Curriculum::query()->whereNull('program_id')->orderBy('code')->get();
        $this->assertSame(['ELEM-2012', 'JHS-2012', 'PRESCHOOL-2006'], $curricula->pluck('code')->all());
        $this->assertSame([Department::Elementary, Department::JuniorHigh, Department::Preschool], $curricula->pluck('department')->all());

        $count = fn (string $code) => Curriculum::query()->where('code', $code)->sole()->subjects()->count();
        // Only the subjects on each grade's curriculum PDF.
        $this->assertSame([11, 81, 63], [$count('PRESCHOOL-2006'), $count('ELEM-2012'), $count('JHS-2012')]);
        $this->assertFalse(Curriculum::query()->where('code', 'JHS-2012')->sole()->subjects()->whereHas('subject', fn ($q) => $q->whereIn('code', ['HSYR1 HR', 'HSYR1 MAPEH']))->exists());

        // Every Basic Education subject of the listing is loaded, with its group and class size; "-S" subjects stay
        // out of the Grade 4-6 curriculum.
        $this->assertSame(419, Subject::query()->whereIn('department', [Department::Preschool, Department::Elementary, Department::JuniorHigh])->count());
        $math = Subject::query()->where('code', 'GSG1 MATH')->sole();
        $this->assertSame(['MATHEMATICS', 'Lecture', 25, 30, '1.0'], [$math->subject_group, $math->category, $math->min_students, $math->max_students, $math->units]);
        $this->assertFalse(Curriculum::query()->where('code', 'ELEM-2012')->sole()->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'like', '%-S'))->exists());

        // Grade 7 enrolls in the Junior High curriculum's Grade 7 subjects (HSYR1).
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->fullYear, $this->level('G7'));
        $this->assertSame(Curriculum::query()->where('code', 'JHS-2012')->value('id'), $enrollment->curriculum_id);
        $this->assertSame(14, $enrollment->subjects()->count());
        $this->assertTrue($enrollment->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'HSYR1 DEV RDG'))->exists());
    }
}
