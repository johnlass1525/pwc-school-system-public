<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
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

        $this->subjects($grade7, null, TermType::FullYear, Department::JuniorHigh, [
            ['FIL7', 'Filipino 7'], ['ENG7', 'English 7'], ['MATH7', 'Mathematics 7'], ['SCI7', 'Science 7'],
            ['AP7', 'Araling Panlipunan 7'], ['ESP7', 'Edukasyon sa Pagpapakatao 7'], ['MAPEH7', 'MAPEH 7'], ['TLE7', 'TLE 7'],
        ]);

        $stemCurriculum = Curriculum::query()->create([
            'program_id' => $stem->id, 'code' => 'STEM-2016', 'name' => 'STEM Strand Curriculum 2016',
            'effective_school_year' => '2016-2017', 'reference' => 'DepEd Order No. 21 s. 2019',
        ]);
        $this->subjects($grade11, $stemCurriculum, TermType::FirstSemester, Department::SeniorHigh, [
            ['OC11', 'Oral Communication'], ['KPWKP', 'Komunikasyon at Pananaliksik'], ['GMATH', 'General Mathematics'],
            ['PRECAL', 'Pre-Calculus'], ['GBIO1', 'General Biology 1'],
        ]);
        $this->subjects($grade11, $stemCurriculum, TermType::SecondSemester, Department::SeniorHigh, [
            ['RW11', 'Reading and Writing'], ['STATS', 'Statistics and Probability'], ['BASCAL', 'Basic Calculus'],
        ]);

        $bsedCurriculum = Curriculum::query()->create([
            'program_id' => $bsed->id, 'code' => 'BSED-2018', 'name' => 'BSEd Curriculum 2018',
            'effective_school_year' => '2018-2019', 'reference' => 'CMO No. 75 s. 2017',
        ]);
        $this->subjects($college1, $bsedCurriculum, TermType::FirstSemester, Department::College, [
            ['GE1', 'Understanding the Self', 3], ['GE4', 'Mathematics in the Modern World', 3],
            ['EDUC101', 'The Child and Adolescent Learner', 3], ['PE1', 'Physical Education 1', 2],
        ]);
        $this->subjects($college1, $bsedCurriculum, TermType::SecondSemester, Department::College, [
            ['GE2', 'Readings in Philippine History', 3], ['GE5', 'Purposive Communication', 3],
            ['EDUC102', 'The Teaching Profession', 3], ['PE2', 'Physical Education 2', 2],
        ]);
        $this->prerequisite($bsedCurriculum, 'EDUC102', 'EDUC101');
        $this->prerequisite($bsedCurriculum, 'PE2', 'PE1');
        $this->prerequisite($stemCurriculum, 'BASCAL', 'PRECAL');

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
                $i < 19 => $service->enroll($student, $full, $grade11, $stem, $einstein), // Senior High: full year
                default => $service->enroll($student, $sem1, $college1, $bsed, $bsed1),
            };
        }
    }

    private function prerequisite(Curriculum $curriculum, string $code, string $requires): void
    {
        $curriculum->subjects()->whereHas('subject', fn ($q) => $q->where('code', $code))->firstOrFail()
            ->prerequisites()->attach(Subject::query()->where('code', $requires)->value('id'));
    }

    /** @param  array<int, array{0: string, 1: string, 2?: int}>  $subjects */
    private function subjects(GradeLevel $level, ?Curriculum $curriculum, TermType $term, Department $department, array $subjects): void
    {
        foreach ($subjects as $order => $row) {
            $subject = Subject::query()->firstOrCreate(
                ['code' => $row[0]],
                ['name' => $row[1], 'department' => $department, 'units' => $row[2] ?? 0],
            );
            CurriculumSubject::query()->create([
                'curriculum_id' => $curriculum?->id,
                'grade_level_id' => $level->id,
                'term_type' => $term,
                'subject_id' => $subject->id,
                'sort_order' => $order,
            ]);
        }
    }
}
