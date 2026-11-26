<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\GradeLevels\GradeLevelResource;
use App\Modules\Registrar\Filament\Resources\Programs\ProgramResource;
use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use Database\Seeders\GradeLevelSeeder;
use Database\Seeders\RegistrarDemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Smoke test: every Registrar screen renders with realistic demo data. */
class RegistrarPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_registrar_screen_renders_for_the_registrar(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, GradeLevelSeeder::class]);
        Filament::setCurrentPanel('admin');
        Student::factory(25)->sequence(fn ($s) => ['student_no' => sprintf('2026-%05d', $s->index + 1)])->create();
        $this->seed(RegistrarDemoSeeder::class);

        $user = \App\Models\User::factory()->create()->assignRole('registrar');
        $this->actingAs($user);

        $enrollment = Enrollment::query()->firstOrFail();
        $college = Enrollment::query()->whereHas('gradeLevel', fn ($q) => $q->where('code', 'COL1'))->firstOrFail();
        $section = Section::query()->firstOrFail();

        $urls = [
            SchoolYearResource::getUrl('index'),
            SchoolYearResource::getUrl('create'),
            SchoolYearResource::getUrl('edit', ['record' => SchoolYear::current()]),
            GradeLevelResource::getUrl('index'),
            GradeLevelResource::getUrl('edit', ['record' => GradeLevel::query()->where('code', 'G11')->first()]),
            ProgramResource::getUrl('index'),
            SubjectResource::getUrl('index'),
            SectionResource::getUrl('index'),
            SectionResource::getUrl('create'),
            SectionResource::getUrl('view', ['record' => $section]),
            SectionResource::getUrl('edit', ['record' => $section]),
            EnrollmentResource::getUrl('index'),
            EnrollmentResource::getUrl('create'),
            EnrollmentResource::getUrl('view', ['record' => $enrollment]),
            EnrollmentResource::getUrl('view', ['record' => $college]),
            EncodeGrades::getUrl(),
            StudentResource::getUrl('view', ['record' => $enrollment->student_id]),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->assertSame(25, Enrollment::query()->count());
    }
}
