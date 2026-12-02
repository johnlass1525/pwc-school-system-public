<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Sample classes for 2026-2027 (testing only): one section per course / year level of the students on file, a class
 * schedule for every subject of the block (no section, room or time clashes, one schedule per subject and Lec/Lab),
 * then a downpayment, a block enrollment and an assessment for each student. Evening-curriculum students get an
 * evening section. Run it on an empty enrollment table; it does not clear anything.
 */
class SampleClasses20262027Seeder extends Seeder
{
    /** @var array<int, string> what was done, for the person running it */
    public array $report = [];

    public function run(): void
    {
        $year = SchoolYear::query()->where('name', '2026-2027')->firstOrFail();
        $firstSem = Term::query()->where('school_year_id', $year->id)->where('type', 'first_semester')->firstOrFail();
        $fullYear = Term::query()->where('school_year_id', $year->id)->where('type', 'full_year')->firstOrFail();

        $rooms = Room::query()->assignable()->whereIn('type', ['classroom', 'lecture_room', 'room'])->orderBy('code')->get()->values();
        $lab = Room::query()->assignable()->where('type', 'computer_laboratory')->first();
        $roomFor = fn (int $i) => $rooms[$i % max(1, $rooms->count())] ?? null;

        $groups = Student::query()->with(['program', 'curriculum', 'gradeLevel'])->orderBy('last_name')->get()
            ->groupBy(fn (Student $s) => $this->groupKey($s));

        $i = 0;
        foreach ($groups as $key => $students) {
            /** @var Student $first */
            $first = $students->first();
            $level = $first->gradeLevel ?? ($first->program?->department === Department::College ? GradeLevel::query()->where('code', 'COL1')->first() : null);
            if (! $level) {
                $this->report[] = "Skipped {$students->count()} student(s) with no year level ({$key}).";

                continue;
            }

            $curriculum = $level->department->requiresProgram() ? $first->curriculum : null;
            $term = $level->department->enrollsPerSemester() ? $firstSem : $fullYear;
            $lines = CurriculumSubject::query()->for($level, $term->type, $curriculum)->with('subject')->orderBy('sort_order')->get();
            if ($lines->isEmpty()) {
                $this->report[] = "Skipped {$key}: no subjects for {$level->name} {$term->type->getLabel()} in the curriculum.";

                continue;
            }

            $evening = $curriculum?->class_schedule?->value === 'evening';
            $section = Section::query()->create([
                'school_year_id' => $year->id,
                'grade_level_id' => $level->id,
                'program_id' => $first->program_id,
                'name' => $this->sectionName($level, $first, $evening),
                'capacity' => 40,
            ]);

            $this->schedule($section, $term, $lines, $curriculum, $roomFor($i++), $lab, $level->department, $evening);
            $this->enroll($students, $term, $level, $section, $curriculum);
            $this->report[] = sprintf('%s: %d subject(s) scheduled, %d student(s) enrolled.', $section->name, $lines->count(), $students->count());
        }

        foreach ($this->report as $line) {
            $this->command?->line($line);
        }
    }

    private function groupKey(Student $student): string
    {
        $evening = $student->curriculum?->class_schedule?->value === 'evening' ? ' EVE' : '';

        return ($student->gradeLevel?->code ?? 'COL1').' '.($student->program?->code ?? '').$evening;
    }

    private function sectionName(GradeLevel $level, Student $student, bool $evening): string
    {
        return match (true) {
            $level->department === Department::College => sprintf('%s %s-A%s', $student->program->code, preg_replace('/\D/', '', $level->code), $evening ? ' EVE' : ''),
            $level->department === Department::SeniorHigh => sprintf('%s %s A', $level->name, ucwords(strtolower($student->program->code))),
            default => "{$level->name} A",
        };
    }

    /**
     * One Lec schedule per subject (and one Lab when it has lab units), placed in the first free slot. The class
     * schedule service refuses clashes, so a refused slot just moves to the next one.
     *
     * @param  Collection<int, CurriculumSubject>  $lines
     */
    private function schedule(Section $section, Term $term, Collection $lines, ?Curriculum $curriculum, ?Room $room, ?Room $lab, Department $department, bool $evening): void
    {
        $college = $department === Department::College;
        $weekday = $evening ? ['17:00', '21:30'] : ['07:30', '17:30'];
        $saturday = ['08:00', '17:00'];
        $alternate = 0;

        foreach ($lines as $line) {
            $subject = $line->subject;
            $lec = (float) $subject->lec_units;
            $labUnits = (float) $subject->lab_units;

            // Lecture: 3 units = M-W-F 1 hour or T-TH 1.5 hours (alternating); 2 units = T-TH 1 hour; basic ed and SHS daily 1 hour.
            $options = ! $college || $lec <= 0
                ? [[['M', 'T', 'W', 'TH', 'F'], 60, $weekday]]
                : match (true) {
                    $lec >= 3 => $alternate++ % 2 === 0
                        ? [[['M', 'W', 'F'], 60, $weekday], [['T', 'TH'], 90, $weekday]]
                        : [[['T', 'TH'], 90, $weekday], [['M', 'W', 'F'], 60, $weekday]],
                    $lec >= 2 => [[['T', 'TH'], 60, $weekday], [['M', 'W'], 60, $weekday]],
                    default => [[['F'], 60, $weekday]],
                };
            $options[] = [['SAT'], (int) max(60, $lec * 60), $saturday];
            $this->place($section, $term, $line, $curriculum, 'lec', $options, $room);

            if ($college && $labUnits > 0) {
                $minutes = (int) ($labUnits * 180);
                $labOptions = $evening
                    ? [[['SAT'], $minutes, $saturday]]
                    : [[['W'], $minutes, $weekday], [['F'], $minutes, $weekday], [['SAT'], $minutes, $saturday]];
                $this->place($section, $term, $line, $curriculum, 'lab', $labOptions, $lab ?? $room);
            }
        }
    }

    /** @param  array<int, array{0: array<int, string>, 1: int, 2: array{0: string, 1: string}}>  $options */
    private function place(Section $section, Term $term, CurriculumSubject $line, ?Curriculum $curriculum, string $component, array $options, ?Room $room): ClassSchedule
    {
        foreach ($options as [$days, $minutes, [$from, $until]]) {
            $start = Carbon::parse($from);
            $end = Carbon::parse($until);
            for ($t = $start->copy(); $t->copy()->addMinutes($minutes)->lte($end); $t->addMinutes(30)) {
                try {
                    return app(ClassScheduleService::class)->save([
                        'term_id' => $term->id, 'section_id' => $section->id, 'subject_id' => $line->subject_id,
                        'curriculum_id' => $curriculum?->id, 'component' => $component, 'subject_term' => $line->term?->value,
                        'days' => $days, 'time_from' => $t->format('H:i'), 'time_to' => $t->copy()->addMinutes($minutes)->format('H:i'),
                        'room_id' => $room?->id, 'offering_type' => 'regular', 'is_requested' => false,
                    ]);
                } catch (ValidationException) {
                    continue;
                }
            }
        }

        throw new \RuntimeException("No free slot for {$line->subject->code} ({$component}) in {$section->name}.");
    }

    /** Downpayment (the scheme's minimum), block enrollment in the section, then the assessment. */
    private function enroll(Collection $students, Term $term, GradeLevel $level, Section $section, ?Curriculum $curriculum): void
    {
        $payments = app(PaymentService::class);
        $assessments = app(AssessmentService::class);
        $downpayment = app(\App\Modules\Accounting\Services\EnrollmentClearanceService::class)->requiredDownpayment($term) ?? 2500;

        foreach ($students as $student) {
            $payments->record($student, ['or_no' => $payments->nextOrNo(), 'method' => PaymentMethod::Cash, 'paid_on' => today()->toDateString(), 'remarks' => 'Sample data'], $downpayment, $term->id);

            $enrollment = app(EnrollmentService::class)->enroll($student, $term, $level, $student->program, $section, $curriculum);

            try {
                $assessments->assess($enrollment, $assessments->schemes($enrollment)->first());
            } catch (ValidationException $e) {
                $this->report[] = "  {$student->student_no}: enrolled, not assessed (".collect($e->errors())->flatten()->first().').';
            }
        }
    }
}
