<?php

namespace Tests\Feature\Registrar;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use Database\Seeders\GradeLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class RegistrarTestCase extends TestCase
{
    use RefreshDatabase;

    protected SchoolYear $year;

    protected Term $fullYear;

    protected Term $firstSem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, GradeLevelSeeder::class]);
        Filament::setCurrentPanel('admin');

        $this->year = SchoolYear::query()->create(['name' => '2026-2027', 'starts_on' => '2026-06-15', 'ends_on' => '2027-04-30', 'is_current' => true]);
        $this->fullYear = $this->year->terms()->create(['type' => TermType::FullYear, 'enrollment_open' => true]);
        $this->firstSem = $this->year->terms()->create(['type' => TermType::FirstSemester, 'enrollment_open' => true, 'is_current' => true]);
    }

    protected function userWithRole(string $role): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    /**
     * A teacher an administrator gave some Registrar pages (teachers have none of their own in Administration): the
     * page permissions only, so what they may do there still comes from the teacher role.
     */
    protected function teacherWithPages(string ...$pages): User
    {
        return $this->userWithRole('teacher')->givePermissionTo(array_map(PageAccess::permission(...), $pages));
    }

    /** Make the user the instructor of the subject in the section this term (Class programs), as an active employee. */
    protected function assignInstructor(User $user, Section $section, Subject|string $subject, Term $term): void
    {
        $employee = $user->employee()->first() ?? Employee::factory()->create([
            'user_id' => $user->id, 'employment_status' => EmploymentStatus::Regular,
        ]);
        ClassSchedule::query()->create([
            'term_id' => $term->id, 'section_id' => $section->id,
            'subject_id' => is_string($subject) ? Subject::query()->where('code', $subject)->value('id') : $subject->id,
            'component' => 'lec', 'days' => ['M'], 'time_from' => '08:00', 'time_to' => '09:00', 'instructor_id' => $employee->id,
        ]);
    }

    protected function level(string $code): GradeLevel
    {
        return GradeLevel::query()->where('code', $code)->firstOrFail();
    }

    protected function program(string $code, Department $department): Program
    {
        return Program::query()->firstOrCreate(['code' => $code], ['name' => $code, 'department' => $department]);
    }

    protected function section(GradeLevel $level, string $name = 'A', ?Program $program = null, int $capacity = 40): Section
    {
        return Section::query()->create([
            'school_year_id' => $this->year->id,
            'grade_level_id' => $level->id,
            'program_id' => $program?->id,
            'name' => $name,
            'capacity' => $capacity,
        ]);
    }

    /**
     * Add subjects to a grade level (Nursery-Grade 10) or, with a program, to that program's
     * curriculum (the given one, or a default "<CODE>-TEST" curriculum).
     *
     * @param  array<int, string>  $codes
     */
    protected function curriculum(GradeLevel $level, TermType $term, array $codes, ?Program $program = null, ?Curriculum $curriculum = null): ?Curriculum
    {
        if ($program && ! $curriculum) {
            $curriculum = Curriculum::query()->firstOrCreate(
                ['code' => "{$program->code}-TEST"],
                ['program_id' => $program->id, 'name' => "{$program->code} test curriculum", 'effective_school_year' => '2018-2019'],
            );
        }

        foreach ($codes as $i => $code) {
            $subject = Subject::query()->firstOrCreate(['code' => $code], ['name' => $code, 'department' => $level->department, 'units' => 3]);
            CurriculumSubject::query()->create([
                'curriculum_id' => $curriculum?->id, 'grade_level_id' => $level->id,
                'term_type' => $term, 'subject_id' => $subject->id, 'sort_order' => $i,
            ]);
        }

        return $curriculum;
    }

    /**
     * The grade College instructors encode for a test's point grade: College grades are entered as 1.00-5.00, so
     * it is returned as it is.
     */
    protected function collegePercent(float $grade): float
    {
        return $grade;
    }
}
