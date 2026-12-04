<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Subject;
use Database\Seeders\SeniorHighGrade11Curricula20262027Seeder;

/** Grade 11 Academics and Tech Pro, Private and Public, 2026-2027. */
class SeniorHighGrade11CurriculaSeederTest extends RegistrarTestCase
{
    public function test_loads_private_and_public_curricula_for_both_strands(): void
    {
        $academics = $this->program('ACADEMICS', Department::SeniorHigh);
        $techPro = $this->program('TECH PRO', Department::SeniorHigh);
        $college = Subject::query()->create(['code' => 'TPC1', 'name' => 'Global Tourism, Geography & Culture', 'department' => Department::College, 'units' => 3]);
        $sample = Curriculum::query()->create(['program_id' => $academics->id, 'code' => 'STEM-INITIAL', 'name' => 'STEM curriculum', 'class_schedule' => ClassSchedule::Private]);

        $this->seed(SeniorHighGrade11Curricula20262027Seeder::class);
        $this->seed(SeniorHighGrade11Curricula20262027Seeder::class);

        $codes = fn (Curriculum $c) => $c->subjects()->with('subject')->orderBy('sort_order')->get()->pluck('subject.code')->all();
        foreach ([[$academics, ['AC1', 'AC2', 'AC3', 'AC4', 'AC5']], [$techPro, ['TPC1', 'TPC2', 'TPC3', 'TPC4', 'TPC5']]] as [$strand, $expected]) {
            foreach ([ClassSchedule::Private, ClassSchedule::Public] as $schedule) {
                $curriculum = Curriculum::query()->where('program_id', $strand->id)->where('class_schedule', $schedule)->where('effective_school_year', '2026-2027')->sole();
                $this->assertSame($expected, $codes($curriculum));
                $this->assertSame([Department::SeniorHigh, true], [$curriculum->department, $curriculum->is_active]);
            }
            $this->assertSame('2026-2027', Curriculum::latestFor($strand)->effective_school_year);
        }

        $this->assertSame('TPC1-COL', $college->fresh()->code);
        $this->assertSame(['Mabisang Komunikasyon/ Effective Communication', Department::SeniorHigh, '80.0'],
            [Subject::query()->where('code', 'TPC1')->sole()->name, Subject::query()->where('code', 'TPC1')->sole()->department, Subject::query()->where('code', 'TPC1')->sole()->lec_hours]);
        $this->assertFalse($sample->fresh()->is_active);
        $this->assertSame('ACADEMICS-PUB-2026', Curriculum::latestFor($academics, ClassSchedule::Public)->code);
    }
}
