<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Modules\Registrar\Models\Subject;
use Database\Seeders\CollegeSubjectListSeeder;
use Livewire\Livewire;

/** The college subject listing from the old system (database/data/college-subject-listing-2026-12-01.csv). */
class SubjectListTest extends RegistrarTestCase
{
    public function test_listing_adds_new_subjects_and_updates_existing_ones(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $itcc = Subject::query()->create(['code' => 'ITCC  001', 'name' => 'Intro to Computing', 'department' => Department::College, 'lec_units' => 2, 'lab_units' => 1]);
        $jhs = Subject::query()->create(['code' => 'MATH7', 'name' => 'Mathematics 7', 'department' => Department::JuniorHigh]);

        $rows = CollegeSubjectListSeeder::rows();
        $this->assertCount(2452, $rows); // 2,453 lines, GEHU 212A listed twice
        $this->assertSame('Intro to Philosophy & Logic', $rows['GEHU 212A']['title']);
        $this->assertSame(['Thesis 1', 'Feasibility Study'], [$rows['BACC 108']['title'], $rows['BACC108']['title']]);

        $this->seed(CollegeSubjectListSeeder::class);

        // Existing subject: title, group, category and class size from the listing; units and code kept.
        $itcc->refresh();
        $this->assertSame(['ITCC  001', 'Introduction to Computing', 'Basic ITE Core Courses', 'Introduction to Computing', 1, 45, '3.0'],
            [$itcc->code, $itcc->name, $itcc->subject_group, $itcc->category, $itcc->min_students, $itcc->max_students, $itcc->units]);

        // New subjects are College, active, 0 units until set.
        $gepe = Subject::query()->where('code', 'GEPE 001')->sole();
        $this->assertSame([Department::College, 'Movement Enhancement', 'PE 1', 'PE', true, '0.0'], [$gepe->department, $gepe->name, $gepe->category, $gepe->subject_group, $gepe->is_active, $gepe->units]);
        $this->assertSame(2453, Subject::query()->count()); // 2,452 listed (ITCC 001 already there) + MATH7
        $this->assertSame('Mathematics 7', $jhs->fresh()->name);

        // Re-running changes nothing.
        $seeder = app(CollegeSubjectListSeeder::class);
        $seeder->run();
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 2452], $seeder->counts);

        Livewire::test(ManageSubjects::class)->searchTable('GEPE 001')->assertCanSeeTableRecords([$gepe])->assertSee('PE 1');
    }
}
