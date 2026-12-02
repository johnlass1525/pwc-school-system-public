<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Subject;
use Database\Seeders\BshmCurricula20202021Seeder;
use Database\Seeders\CollegeSubjectListSeeder;
use Database\Seeders\CourseListSeeder;

/** BSHM Regular and Evening curricula 2020-2021 from the old system. */
class BshmCurriculumTest extends RegistrarTestCase
{
    public function test_bshm_regular_and_evening_curricula_load(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $this->seed([CourseListSeeder::class, CollegeSubjectListSeeder::class]);
        $this->seed(BshmCurricula20202021Seeder::class);
        $this->seed(BshmCurricula20202021Seeder::class); // safe to re-run

        $regular = Curriculum::query()->whereHas('program', fn ($q) => $q->where('code', 'BSHM'))->sole();
        $evening = Curriculum::query()->whereHas('program', fn ($q) => $q->where('code', 'BSHM - EP'))->sole();
        $this->assertSame([ClassSchedule::Regular, ClassSchedule::Evening, '2020-2021'], [$regular->class_schedule, $evening->class_schedule, $evening->effective_school_year]);

        foreach ([$regular, $evening] as $curriculum) {
            $lines = CurriculumSubject::query()->with('subject')->where('curriculum_id', $curriculum->id)->get();
            $this->assertCount(60, $lines);
            $this->assertSame(176.0, (float) $lines->sum(fn ($l) => (float) $l->subject->units));
        }

        // Year levels and semesters as printed: the evening program runs to 5th year.
        $line = fn (Curriculum $c, string $code) => CurriculumSubject::query()->with(['gradeLevel', 'prerequisites', 'options'])
            ->where('curriculum_id', $c->id)->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
        $this->assertSame(['COL1', TermType::Summer], [$line($regular, 'GECC 006')->gradeLevel->code, $line($regular, 'GECC 006')->term_type]);
        $this->assertSame(['COL4', 'COL5'], [$line($regular, 'HPRC 001')->gradeLevel->code, $line($evening, 'HPRC 001')->gradeLevel->code]);

        // Prerequisites in the printed order, and the GE elective options.
        $this->assertSame('HMPC 006, HMPC 007, HMPC 005, HMPC 008, HMPC 003, HMPC 001, HMPC 002, HMPC 004', $line($evening, 'HPRC 001')->prerequisiteCodes());
        $this->assertSame('GEPE 002, GEPE 001', $line($regular, 'GEPE 003')->prerequisiteCodes());
        $this->assertSame(['GEEL 001', 'GEEL 001B', 'GEEL 001C'], $line($regular, 'GEEL 001A')->options->pluck('code')->sort()->values()->all());

        // Subjects without units got the curriculum's hours and units.
        $kitchen = Subject::query()->where('code', 'HMPC 001')->sole();
        $this->assertSame(['1.0', '2.0', '3.0', '18.0', '36.0'], [$kitchen->lec_units, $kitchen->lab_units, $kitchen->units, $kitchen->lec_hours, $kitchen->lab_hours]);
    }
}
