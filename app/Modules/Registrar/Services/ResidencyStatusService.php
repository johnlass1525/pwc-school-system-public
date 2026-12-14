<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\RegistrarMessage;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;

/**
 * Registrar > Residency Status (old system's RESIDENCY STATUS MONITORING): a student's messages, course, units required
 * and earned, GWA, the courses taken here, and every subject taken in this school (all courses, any remark), semester by
 * semester (cross-enrolled subjects from other schools left out).
 */
class ResidencyStatusService
{
    public function __construct(private ChecklistService $checklists) {}

    /**
     * Every subject the student took in this school, in every course, whatever the remark (passed, failed, INC,
     * dropped, withdrawn), semester by semester; the header is for the student's current course.
     *
     * @return array{student: Student, messages: list<string>, course: ?string, curriculum_year: ?string,
     *     units_required: ?float, year: ?string, status: ?string, credit_earned: float, gwa: ?float, uses_points: bool,
     *     courses: list<array{id: int, name: string, major: ?string}>, program_id: ?int, remarks: ?string,
     *     terms: list<array{label: string, rows: list<array<string, mixed>>, units_completed: float}>}
     */
    public function build(Student $student): array
    {
        $student->loadMissing(['program', 'gradeLevel', 'curriculum.program', 'entranceData', 'transcriptRemark']);
        $curriculum = $student->curriculum;

        $enrollments = $student->enrollments()->with(['term.schoolYear', 'gradeLevel', 'program', 'subjects.subject'])->get()
            ->sortBy(fn (Enrollment $e) => [$e->term->schoolYear->starts_on?->timestamp ?? 0, $e->term->starts_on?->timestamp ?? 0, $e->term_id])
            ->values();
        $terms = $enrollments->map(fn (Enrollment $e) => $this->term($e))->filter(fn (array $t) => $t['rows'] !== [])->values()->all();

        $lines = $enrollments->flatMap(fn (Enrollment $e) => $this->lines($e));
        $passed = $lines->filter(fn (EnrollmentSubject $line) => $line->remark === SubjectRemark::Passed);
        $graded = $lines->filter(fn (EnrollmentSubject $line) => $line->final_grade !== null
            && in_array($line->remark, [SubjectRemark::Passed, SubjectRemark::Failed], true));
        $latest = $enrollments->reject(fn (Enrollment $e) => $e->status === EnrollmentStatus::Withdrawn)->last() ?? $enrollments->last();
        $department = $curriculum?->department ?? $latest?->gradeLevel?->department ?? $student->gradeLevel?->department;
        $usesPoints = $department?->usesPointScale() ?? false;
        $program = $student->program ?? $latest?->program;

        return [
            'student' => $student,
            'messages' => $this->messages($student),
            'course' => $curriculum?->program_title ?: ($program?->name ? mb_strtoupper($program->name) : $department?->getLabel()),
            'curriculum_year' => $curriculum?->effective_school_year,
            'units_required' => $curriculum ? (float) $this->checklists->build($student)['totals']['units_required'] : null,
            'year' => ($latest?->gradeLevel ?? $student->gradeLevel)?->name,
            'status' => $student->regularity?->getLabel(),
            'credit_earned' => (float) $passed->sum(fn (EnrollmentSubject $line) => $line->unitsCredited()),
            'gwa' => $graded->isEmpty() ? null : ($usesPoints
                ? ReportCardService::weighted($graded->map(fn (EnrollmentSubject $line) => ['grade' => (float) $line->final_grade, 'units' => $line->unitsEnrolled()])->values())
                : (float) $graded->avg('final_grade')),
            'uses_points' => $usesPoints,
            'courses' => $this->courses($student, $enrollments),
            'program_id' => $program?->id ? (int) $program->id : null,
            'remarks' => $student->transcriptRemark?->remarks,
            'terms' => $terms,
        ];
    }

    /** @return list<string> the Message System messages for the student that target Residency Status */
    public function messages(Student $student): array
    {
        return RegistrarMessage::query()->forStudent($student, 'residency_status')->get()
            ->map(fn (RegistrarMessage $m) => $m->text())->all();
    }

    /**
     * Courses the student was enrolled in here, the current course first.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return list<array{id: int, name: string, major: ?string}>
     */
    private function courses(Student $student, Collection $enrollments): array
    {
        $programs = $enrollments->pluck('program')->filter()->unique('id');
        if ($student->program && ! $programs->contains('id', $student->program_id)) {
            $programs->push($student->program);
        }

        return $programs->sortBy(fn (Program $p) => $p->id === $student->program_id ? 0 : 1)->values()
            ->map(fn (Program $p) => [
                'id' => (int) $p->id,
                'name' => mb_strtoupper($p->name),
                'major' => $student->curriculum?->program_id === $p->id && $student->curriculum->major ? mb_strtoupper($student->curriculum->major) : null,
            ])->all();
    }

    /** @return array{label: string, rows: list<array<string, mixed>>, units_completed: float} */
    private function term(Enrollment $enrollment): array
    {
        $lines = $this->lines($enrollment);
        $schoolYear = str_replace('-', ' - ', $enrollment->term->schoolYear->name);
        $level = preg_replace('/^(\d+)(st|nd|rd|th)\b/i', '$1', (string) $enrollment->gradeLevel->name);
        $term = str_replace('Semester', 'Sem', $enrollment->term->type->getLabel());

        return [
            'label' => "{$level}/{$term},SY {$schoolYear}",
            'rows' => $lines->map(function (EnrollmentSubject $line) {
                $subject = $line->subject;

                return [
                    'code' => $subject->code,
                    'name' => $subject->name,
                    'lec' => $line->part === 'lab' ? 0.0 : (float) $subject->lec_units,
                    'lab' => $line->part === 'lec' ? 0.0 : (float) $subject->lab_units,
                    'credit' => $line->remark === SubjectRemark::Passed ? $line->unitsCredited() : 0.0,
                    'grade' => self::grade($line->final_grade) ?? ($line->remark === SubjectRemark::Incomplete ? 'inc' : $line->remark?->getLabel()),
                    'remark' => $line->remark?->getLabel(),
                ];
            })->values()->all(),
            'units_completed' => (float) $lines->filter(fn (EnrollmentSubject $line) => $line->remark === SubjectRemark::Passed)
                ->sum(fn (EnrollmentSubject $line) => $line->unitsCredited()),
        ];
    }

    /**
     * Subjects taken in this school in the enrollment that have a grade or a remark (passed, failed, INC, dropped,
     * withdrawn); subjects with no grade yet and cross-enrolled subjects taken in another school are left out.
     *
     * @return Collection<int, EnrollmentSubject>
     */
    private function lines(Enrollment $enrollment): Collection
    {
        return $enrollment->subjects
            ->filter(fn (EnrollmentSubject $line) => blank($line->taken_at) && ($line->remark !== null || $line->final_grade !== null))
            ->sortBy('id')->values();
    }

    /** "1.75", "1.5", "1.0", "88": the final grade without trailing zeros, one decimal kept. */
    public static function grade(mixed $grade): ?string
    {
        if ($grade === null || $grade === '') {
            return null;
        }
        $text = rtrim(rtrim(number_format((float) $grade, 2, '.', ''), '0'), '.');

        return str_contains($text, '.') || (float) $grade > 5 ? $text : "{$text}.0";
    }
}
