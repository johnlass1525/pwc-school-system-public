<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Seeder;

/**
 * Sample programs, subjects, curriculum, a school year, sections and enrollments
 * for local development. Real school data should be entered in Registrar setup.
 */
class RegistrarDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (SchoolYear::query()->exists()) {
            return;
        }

        $year = SchoolYear::query()->create(['name' => '2026-2027', 'starts_on' => '2026-06-15', 'ends_on' => '2027-04-30']);
        $year->makeCurrent();
        foreach (TermType::cases() as $type) {
            $year->terms()->create(['type' => $type, 'enrollment_open' => in_array($type, [TermType::FullYear, TermType::FirstSemester], true)]);
        }

        $stem = Program::query()->create(['code' => 'STEM', 'name' => 'Science, Technology, Engineering and Mathematics', 'department' => Department::SeniorHigh]);
        Program::query()->create(['code' => 'ABM', 'name' => 'Accountancy, Business and Management', 'department' => Department::SeniorHigh]);
        $bsed = Program::query()->create(['code' => 'BSEd', 'name' => 'Bachelor of Secondary Education', 'department' => Department::College]);

        $grade7 = GradeLevel::query()->where('code', 'G7')->firstOrFail();
        $grade11 = GradeLevel::query()->where('code', 'G11')->firstOrFail();
        $college1 = GradeLevel::query()->where('code', 'COL1')->firstOrFail();

        $this->curriculum($grade7, null, TermType::FullYear, Department::JuniorHigh, [
            ['FIL7', 'Filipino 7'], ['ENG7', 'English 7'], ['MATH7', 'Mathematics 7'], ['SCI7', 'Science 7'],
            ['AP7', 'Araling Panlipunan 7'], ['ESP7', 'Edukasyon sa Pagpapakatao 7'], ['MAPEH7', 'MAPEH 7'], ['TLE7', 'TLE 7'],
        ]);
        $this->curriculum($grade11, null, TermType::FirstSemester, Department::SeniorHigh, [
            ['OC11', 'Oral Communication'], ['KPWKP', 'Komunikasyon at Pananaliksik'], ['GMATH', 'General Mathematics'],
        ]);
        $this->curriculum($grade11, $stem, TermType::FirstSemester, Department::SeniorHigh, [
            ['PRECAL', 'Pre-Calculus'], ['GBIO1', 'General Biology 1'],
        ]);
        $this->curriculum($college1, $bsed, TermType::FirstSemester, Department::College, [
            ['GE1', 'Understanding the Self', 3], ['GE4', 'Mathematics in the Modern World', 3],
            ['EDUC101', 'The Child and Adolescent Learner', 3], ['PE1', 'Physical Education 1', 2],
        ]);

        $rizal = Section::query()->create(['school_year_id' => $year->id, 'grade_level_id' => $grade7->id, 'name' => 'Rizal', 'adviser_name' => 'Ms. Santos', 'capacity' => 40]);
        $einstein = Section::query()->create(['school_year_id' => $year->id, 'grade_level_id' => $grade11->id, 'program_id' => $stem->id, 'name' => 'STEM-A', 'capacity' => 40]);
        $bsed1 = Section::query()->create(['school_year_id' => $year->id, 'grade_level_id' => $college1->id, 'program_id' => $bsed->id, 'name' => 'BSEd 1-A', 'capacity' => 40]);

        $full = Term::query()->where('school_year_id', $year->id)->where('type', TermType::FullYear)->firstOrFail();
        $sem1 = Term::query()->where('school_year_id', $year->id)->where('type', TermType::FirstSemester)->firstOrFail();

        $service = app(EnrollmentService::class);
        $students = Student::query()->active()->orderBy('id')->get();
        foreach ($students as $i => $student) {
            match (true) {
                $i < 12 => $service->enroll($student, $full, $grade7, null, $rizal),
                $i < 19 => $service->enroll($student, $sem1, $grade11, $stem, $einstein),
                default => $service->enroll($student, $sem1, $college1, $bsed, $bsed1),
            };
        }
    }

    /** @param  array<int, array{0: string, 1: string, 2?: int}>  $subjects */
    private function curriculum(GradeLevel $level, ?Program $program, TermType $term, Department $department, array $subjects): void
    {
        foreach ($subjects as $order => $row) {
            $subject = Subject::query()->firstOrCreate(
                ['code' => $row[0]],
                ['name' => $row[1], 'department' => $department, 'units' => $row[2] ?? 0],
            );
            CurriculumSubject::query()->create([
                'grade_level_id' => $level->id,
                'program_id' => $program?->id,
                'term_type' => $term,
                'subject_id' => $subject->id,
                'sort_order' => $order,
            ]);
        }
    }
}
