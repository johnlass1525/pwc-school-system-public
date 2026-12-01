<?php

namespace Tests\Feature\Registrar;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Programs\Pages\ManagePrograms;
use App\Modules\Registrar\Models\Program;
use Database\Seeders\CourseListSeeder;
use Database\Seeders\TuitionFees20262027Seeder;
use Livewire\Livewire;

/** The old system's course listing (database/data/courses-2026-12-01.csv) and its tuition. */
class CourseListTest extends RegistrarTestCase
{
    public function test_courses_load_with_details_and_tuition(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College); // already here: updated, not duplicated

        $this->seed(CourseListSeeder::class);
        $seeder = app(CourseListSeeder::class);
        $seeder->run(); // safe to re-run
        $this->assertSame(['added' => 0, 'updated' => 104, 'skipped' => 19], $seeder->counts); // Senior High courses not added

        $this->assertSame(104 + 2, Program::query()->count()); // + Academics, Tech Pro
        $this->assertSame(['ACADEMICS', 'TECH PRO'], Program::query()->where('department', Department::SeniorHigh)->orderBy('code')->pluck('code')->all());
        $this->assertSame('BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', $bsit->fresh()->name);
        $fm = Program::query()->where('code', 'BSBA - EP FM')->sole();
        $this->assertSame(['FINANCIAL MANAGEMENT', 'Baccalaureate', 'College', ClassSchedule::Evening, true], [$fm->major, $fm->classification, $fm->offering, $fm->class_schedule, $fm->is_active]);
        $this->assertSame(['INDUSTRIAL DESIGN', 'INTERIOR DESIGN'], [Program::query()->where('code', 'BFA ID (INDUSTRIAL)')->value('major'), Program::query()->where('code', 'BFA ID (INTERIOR)')->value('major')]);
        $this->assertSame('Technical Vocational Education and Training', Program::query()->where('code', 'TVET-COK')->value('offering'));

        // Tuition by code and major: evening rates per year level, regular 791.03, diploma totals.
        $this->seed(TuitionFees20262027Seeder::class);
        $rate = fn (string $code, ?string $level = null) => Fee::query()->where('category', FeeCategory::Tuition)
            ->where('program_id', Program::query()->where('code', $code)->value('id'))
            ->where('grade_level_id', $level ? $this->level($level)->id : null)->value('amount');
        $this->assertSame(['550.00', '350.00'], [$rate('BSBA - EP FM', 'COL1'), $rate('BSBA - EP FM', 'COL5')]);
        $this->assertSame(['500.00', '791.03', '791.03', '38310.00'], [$rate('BSED - EVENING MATH', 'COL2'), $rate('BSBA MM'), $rate('BFA ID (INTERIOR)'), $rate('DPS-FT')]);
        $this->assertNull($rate('TVET-COK')); // not on the tuition list: the College default

        Livewire::test(ManagePrograms::class)->searchTable('BSBA - EP FM')->assertCanSeeTableRecords([$fm])->assertSee('FINANCIAL MANAGEMENT');
    }
}
