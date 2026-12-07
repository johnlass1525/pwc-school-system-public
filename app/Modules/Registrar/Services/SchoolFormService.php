<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\ShsSubjectType;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * DepEd school forms in their published layouts: SF1 School Register (per section), SF9 Learner's Progress Report
 * Card (Elementary / Junior High / Senior High) and SF10 Learner's Permanent Academic Record (ES / JHS / SHS).
 * Attendance and observed values on SF9 print blank, for the adviser to fill in by hand.
 */
class SchoolFormService
{
    /** SF10 / SF9 versions: the departments each covers. */
    public const LEVELS = [
        'es' => [Department::Preschool, Department::Elementary],
        'jhs' => [Department::JuniorHigh],
        'shs' => [Department::SeniorHigh],
    ];

    public function __construct(
        private ReportCardService $reportCards,
        private GradingService $grading,
        private SignatoryService $signatories,
    ) {}

    /** ES, JHS or SHS, for a department (college has none). */
    public static function levelOf(Department $department): ?string
    {
        foreach (self::LEVELS as $level => $departments) {
            if (in_array($department, $departments, true)) {
                return $level;
            }
        }

        return null;
    }

    /** @return array<string, mixed> SF1: the section's learners for the term, boys first, with their totals */
    public function sf1(Section $section, Term $term): array
    {
        $section->loadMissing(['gradeLevel', 'schoolYear']);
        $enrollments = $section->enrollments()
            ->where('enrollments.term_id', $term->id)
            ->with(['student.guardians'])
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderByDesc('students.sex')->orderBy('students.last_name')->orderBy('students.first_name')
            ->select('enrollments.*')
            ->get();
        $asOf = self::firstFridayOfJune((int) $section->schoolYear->starts_on->format('Y'));
        $learners = $enrollments->map(fn (Enrollment $e) => $this->sf1Row($e, $term, $asOf));

        return [
            'section' => $section,
            'term' => $term,
            'header' => $this->header($section->gradeLevel->department, $section->schoolYear->name),
            'ageAsOf' => $asOf,
            'learners' => $learners,
            'male' => $learners->where('sex', 'M')->values(),
            'female' => $learners->where('sex', 'F')->values(),
            'sign' => $this->signatories->for($section->gradeLevel->department),
        ];
    }

    /** @return array<string, mixed> SF9 of one enrollment */
    public function sf9(Enrollment $enrollment): array
    {
        $enrollment->loadMissing(['student', 'term.schoolYear', 'gradeLevel', 'program', 'section', 'curriculum', 'subjects.subject', 'subjects.grades']);
        $department = $enrollment->gradeLevel->department;
        $student = $enrollment->student;
        $card = $this->record($enrollment);
        $year = $enrollment->term->schoolYear;

        return [
            ...$card,
            'level' => self::levelOf($department),
            'header' => $this->header($department, $year->name),
            'student' => $student,
            'age' => $student->birthdate ? (int) $student->birthdate->diffInYears(self::firstFridayOfJune((int) $year->starts_on->format('Y'))) : null,
            'months' => $this->months($year->starts_on, $year->ends_on),
            'coreValues' => config('deped.core_values'),
            'marking' => config('deped.marking'),
            'descriptors' => config('deped.descriptors'),
            'sign' => $this->signatories->forEnrollment($enrollment),
            'adviser' => $enrollment->section?->adviser_name,
        ];
    }

    /** @return array<string, mixed> SF9 of every learner of a section in the term */
    public function sectionSf9(Section $section, Term $term): array
    {
        return ['cards' => $section->enrollments()
            ->where('enrollments.term_id', $term->id)
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderByDesc('students.sex')->orderBy('students.last_name')->orderBy('students.first_name')
            ->select('enrollments.*')
            ->get()
            ->map(fn (Enrollment $e) => $this->sf9($e))->all()];
    }

    /** @return array<string, mixed> SF10 of a student for ES, JHS or SHS: every school year there, oldest first */
    public function sf10(Student $student, string $level): array
    {
        $departments = self::LEVELS[$level];
        $enrollments = $student->enrollments()
            ->whereHas('gradeLevel', fn ($q) => $q->whereIn('department', $departments))
            ->whereIn('status', [EnrollmentStatus::Enrolled, EnrollmentStatus::Completed])
            ->with(['term.schoolYear', 'gradeLevel', 'program', 'section', 'curriculum', 'subjects.subject', 'subjects.grades'])
            ->get()
            ->sortBy(fn (Enrollment $e) => [$e->gradeLevel->sort_order, $e->term->schoolYear->starts_on])
            ->values();
        // SF10-ES: scholastic records are Grades 1-6; Kinder only shows as the eligibility.
        $records = $enrollments->reject(fn (Enrollment $e) => $e->gradeLevel->department === Department::Preschool)
            ->map(fn (Enrollment $e) => [
                ...$this->record($e),
                'header' => $this->header($e->gradeLevel->department, $e->term->schoolYear->name),
                'sign' => $this->signatories->forEnrollment($e),
                'adviser' => $e->section?->adviser_name,
            ])->values();
        $last = $records->last();

        return [
            'level' => $level,
            'student' => $student,
            'header' => $this->header($departments[0], $last ? $last['enrollment']->term->schoolYear->name : ''),
            'records' => $records,
            'eligibility' => $this->eligibility($student, $level, $enrollments),
            'nextGrade' => $last && $last['average'] !== null && ! $last['hasFailed'] ? $this->nextGrade($last['enrollment']) : null,
            'lastSchoolYear' => $last ? $last['enrollment']->term->schoolYear->name : null,
            'shsTrack' => $level === 'shs' && $last ? $last['enrollment']->program?->name : null,
            'sign' => $this->signatories->for($departments[count($departments) - 1]),
            'descriptors' => config('deped.descriptors'),
        ];
    }

    /** SF10 versions a student has records for. @return array<string, string> level => label */
    public function sf10Levels(Student $student): array
    {
        $departments = $student->enrollments()->with('gradeLevel')->get()->pluck('gradeLevel.department')->unique();

        return collect(['es' => 'SF10-ES (Elementary)', 'jhs' => 'SF10-JHS (Junior High)', 'shs' => 'SF10-SHS (Senior High)'])
            ->filter(fn ($label, $level) => $departments->contains(fn (Department $d) => in_array($d, self::LEVELS[$level], true) && $d !== Department::Preschool))
            ->all();
    }

    public function sf1Pdf(Section $section, Term $term): DomPdf
    {
        return $this->pdf('registrar::pdf.sf1', $this->sf1($section, $term), 'legal', 'landscape');
    }

    public function sf9Pdf(Enrollment $enrollment): DomPdf
    {
        return $this->pdf('registrar::pdf.sf9', ['cards' => [$this->sf9($enrollment)]], 'legal', 'landscape');
    }

    public function sectionSf9Pdf(Section $section, Term $term): DomPdf
    {
        return $this->pdf('registrar::pdf.sf9', $this->sectionSf9($section, $term), 'legal', 'landscape');
    }

    public function sf10Pdf(Student $student, string $level): DomPdf
    {
        return $this->pdf('registrar::pdf.sf10', $this->sf10($student, $level), 'folio', 'portrait');
    }

    /** SF1 ages are counted as of the first Friday of June of the school year (DepEd). */
    public static function firstFridayOfJune(int $year): CarbonImmutable
    {
        $june = CarbonImmutable::create($year, 6, 1);

        return $june->isFriday() ? $june : $june->next(CarbonImmutable::FRIDAY);
    }

    /** "DELA CRUZ, JUAN JR., SANTOS" (last, first, extension, middle). */
    public static function learnerName(Student $student): string
    {
        return mb_strtoupper(implode(', ', array_filter([$student->last_name, trim($student->first_name.' '.($student->suffix ?? '')), $student->middle_name])));
    }

    /** @return array<string, mixed> */
    private function sf1Row(Enrollment $e, Term $term, CarbonImmutable $asOf): array
    {
        $s = $e->student;
        $guardian = fn (GuardianRelationship ...$relationships) => $s->guardians
            ->first(fn (Guardian $g) => in_array($g->pivot->relationship, $relationships, true));
        $father = $guardian(GuardianRelationship::Father);
        $mother = $guardian(GuardianRelationship::Mother);
        $other = $guardian(GuardianRelationship::Guardian, GuardianRelationship::Grandparent, GuardianRelationship::Sibling, GuardianRelationship::Other);
        $primary = $s->guardians->firstWhere('pivot.is_primary', true) ?? $s->guardians->first();
        $name = fn (?Guardian $g) => $g ? mb_strtoupper(implode(', ', array_filter([$g->last_name, $g->first_name, $g->middle_name]))) : '';

        return [
            'lrn' => $s->lrn,
            'name' => self::learnerName($s),
            'sex' => $s->sex?->value === 'female' ? 'F' : 'M',
            'birthdate' => $s->birthdate?->format('m/d/Y'),
            'age' => $s->birthdate ? (int) $s->birthdate->diffInYears($asOf) : null,
            'mother_tongue' => $s->mother_tongue,
            'ethnic_group' => $s->ethnic_group,
            'religion' => $s->religion,
            'house_street' => $s->house_street ?: ($s->barangay || $s->city ? null : $s->address),
            'barangay' => $s->barangay,
            'city' => $s->city,
            'province' => $s->province,
            'father' => $name($father),
            'mother' => $name($mother),
            'guardian' => $name($other),
            'relationship' => $other?->pivot->relationship?->getLabel(),
            'contact' => $primary?->contact_no ?: $s->contact_no,
            'remarks' => $this->sf1Remarks($e, $term),
        ];
    }

    private function sf1Remarks(Enrollment $e, Term $term): ?string
    {
        if ($e->status === EnrollmentStatus::Withdrawn) {
            return 'DRP';
        }
        $s = $e->student;
        if ($s->entry_term_id === $term->id) {
            return match ($s->entry_status) {
                EntryStatus::Transferee => 'T/I',
                EntryStatus::Returnee => 'B/A',
                default => null,
            };
        }

        return null;
    }

    /**
     * One school year's grades: the learning areas (Senior High: per semester, with their type), the quarterly
     * and final grades, remarks and the general average.
     *
     * @return array<string, mixed>
     */
    private function record(Enrollment $enrollment): array
    {
        $department = $enrollment->gradeLevel->department;
        $periods = $this->grading->periods($department, $enrollment->term->school_year_id);
        $semesters = $department === Department::SeniorHigh && $enrollment->curriculum_id
            ? CurriculumSubject::query()->where('curriculum_id', $enrollment->curriculum_id)->pluck('term_type', 'subject_id')
            : collect();

        $rows = $enrollment->subjects->reject->hide_on_records->sortBy('id')->map(fn (EnrollmentSubject $s) => [
            'name' => $s->subject->name,
            'code' => $s->subject->code,
            'group' => $s->subject->subject_group,
            'type' => $s->subject->shs_type instanceof ShsSubjectType ? $s->subject->shs_type->getLabel() : null,
            'semester' => ($t = $semesters[$s->subject_id] ?? null) ? (is_string($t) ? $t : $t->value) : null,
            'grades' => collect($periods)->map(fn ($label, $period) => $s->gradeFor($period)?->grade)->all(),
            'final' => $s->final_grade,
            'remark' => $s->remark?->getLabel(),
        ])->values();

        $counted = $enrollment->subjects->reject(fn (EnrollmentSubject $s) => (bool) $s->remark?->isDropped());

        return [
            'enrollment' => $enrollment,
            'periods' => $periods,
            'rows' => $rows,
            // Senior High: two semesters of two quarters each, with a general average per semester.
            'semesters' => $department === Department::SeniorHigh ? $this->semesters($rows) : [],
            'average' => $this->reportCards->average($enrollment->subjects, false),
            'hasFailed' => $counted->contains(fn (EnrollmentSubject $s) => $s->remark === SubjectRemark::Failed),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, array{label: string, rows: Collection<int, array<string, mixed>>, average: ?float}>
     */
    private function semesters(Collection $rows): array
    {
        $semesters = [];
        foreach (['first_semester' => 'First Semester', 'second_semester' => 'Second Semester'] as $key => $label) {
            $semesterRows = $rows->filter(fn ($r) => ($r['semester'] ?? 'first_semester') === $key)->values();
            $finals = $semesterRows->pluck('final');
            $semesters[$key] = [
                'label' => $label,
                'rows' => $semesterRows,
                'average' => $semesterRows->isNotEmpty() && ! $finals->contains(null) ? round($finals->avg()) : null,
            ];
        }

        return $semesters;
    }

    /**
     * Eligibility for the level: Kinder for SF10-ES, the elementary completion for SF10-JHS, the junior high
     * completion for SF10-SHS; from this school's records when the student finished the level below here.
     *
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>
     */
    private function eligibility(Student $student, string $level, Collection $enrollments): array
    {
        $previous = match ($level) {
            'jhs' => 'G6',
            'shs' => 'G10',
            default => null,
        };
        $ownCompletion = $previous ? $student->enrollments()
            ->whereHas('gradeLevel', fn ($q) => $q->where('code', $previous))
            ->with(['subjects', 'term.schoolYear'])->get()->last() : null;
        $ownAverage = $ownCompletion ? $this->reportCards->average($ownCompletion->subjects, false) : null;
        $school = config('school');

        return [
            'kinder' => $level === 'es' && ($student->enrollments()->whereHas('gradeLevel', fn ($q) => $q->where('code', 'K'))->exists()
                || filled($student->last_school)),
            'completer' => $ownAverage !== null || $student->last_school_average !== null,
            'average' => $ownAverage ?? $student->last_school_average,
            'school' => $ownAverage !== null ? $school['name'] : $student->last_school,
            'school_id' => $ownAverage !== null ? $school['deped_school_id'] : $student->last_school_deped_id,
            'school_address' => $ownAverage !== null ? $school['address'] : $student->last_school_address,
            'completed_on' => $ownCompletion?->term->schoolYear->ends_on ?? $student->last_school_completed_on,
            'admitted_on' => $enrollments->first()?->enrolled_at ?? $student->admitted_on,
        ];
    }

    private function nextGrade(Enrollment $enrollment): ?string
    {
        $code = $enrollment->gradeLevel->code;

        return match (true) {
            $code === 'K' => 'Grade 1',
            (bool) preg_match('/^G(\d+)$/', $code, $m) && (int) $m[1] < 12 => 'Grade '.((int) $m[1] + 1),
            $code === 'G12' => 'College',
            default => null,
        };
    }

    /** @return array<string, string> the region / division / district / school header of a form */
    private function header(Department $department, string $schoolYear): array
    {
        $school = config('school');

        return [
            'region' => config('deped.region'),
            'division' => config('deped.division'),
            'district' => config('deped.district'),
            'school' => $school['name'],
            'school_id' => $school['deped_school_id'],
            'address' => $school['address'],
            'school_year' => $schoolYear,
        ];
    }

    /** @return array<int, string> month labels of the school year, e.g. Jun ... Apr */
    private function months(?\DateTimeInterface $from, ?\DateTimeInterface $to): array
    {
        if (! $from || ! $to) {
            return ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar', 'Apr'];
        }
        $months = [];
        for ($m = CarbonImmutable::parse($from)->startOfMonth(); $m <= CarbonImmutable::parse($to); $m = $m->addMonth()) {
            $months[] = $m->format('M');
        }

        return array_slice($months, 0, 12);
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data, string $paper, string $orientation): DomPdf
    {
        return Pdf::loadView($view, [...$data, 'school' => app(DocumentService::class)->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper($paper, $orientation);
    }
}
