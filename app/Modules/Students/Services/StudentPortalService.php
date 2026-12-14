<?php

namespace App\Modules\Students\Services;

use App\Modules\Accounting\Services\InstallmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Models\FacultyAttendance;
use App\Modules\Faculty\Models\FacultyRecord;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\Registrar\Enums\ClassComponent;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\ReportCardService;
use App\Modules\Students\Enums\StudentPortalPage;
use App\Modules\Students\Models\Student;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StudentPortalService
{
    private ?bool $hasGradeSheets = null;

    private ?bool $hasGradeRelease = null;

    public function __construct(
        private LedgerService $ledger,
        private InstallmentService $installments,
        private ChecklistService $checklists,
        private GradeSheetService $gradeSheets,
        private GradingService $grading,
    ) {}

    /**
     * @param  array<string, mixed>  $selection
     * @return array<string, mixed>
     */
    public function viewData(StudentPortalPage $screen, Student $student, array $selection): array
    {
        $enrollments = $student->enrollments()->with(['term.schoolYear', 'section', 'program', 'gradeLevel'])
            ->get()->sortByDesc(fn (Enrollment $enrollment): array => [$enrollment->term->schoolYear->starts_on->timestamp, $enrollment->term_id])
            ->values();
        $enrollment = $this->selectedEnrollment($selection, $enrollments);

        return [
            'student' => $student,
            'screen' => $screen,
            'enrollments' => $enrollments,
            'enrollment' => $enrollment,
            ...$this->data($screen, $student, $enrollments, $enrollment),
        ];
    }

    /**
     * @param  array<string, mixed>  $selection
     * @param  Collection<int, Enrollment>  $enrollments
     */
    private function selectedEnrollment(array $selection, Collection $enrollments): ?Enrollment
    {
        $schoolYear = $selection['school_year'] ?? null;
        $semester = $selection['semester'] ?? null;
        if ($schoolYear !== null || $semester !== null) {
            $schoolYearId = filter_var($schoolYear, FILTER_VALIDATE_INT);
            $semesterId = filter_var($semester, FILTER_VALIDATE_INT);
            $enrollment = $enrollments->first(fn (Enrollment $record): bool => ($schoolYear === null || $record->term->school_year_id === $schoolYearId)
                && ($semester === null || $record->term_id === $semesterId));
            abort_if($enrollment === null, 404);

            return $enrollment;
        }

        $selectedEnrollment = $selection['enrollment'] ?? null;
        if ($selectedEnrollment === null) {
            return $enrollments->first();
        }

        $enrollment = $enrollments->firstWhere('id', filter_var($selectedEnrollment, FILTER_VALIDATE_INT) ?: 0);
        abort_if($enrollment === null, 404);

        return $enrollment;
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>
     */
    public function data(StudentPortalPage $screen, Student $student, Collection $enrollments, ?Enrollment $enrollment): array
    {
        if ($screen->usesSelectedEnrollment() && $enrollment === null) {
            return [];
        }

        return match ($screen) {
            StudentPortalPage::Enrollment => ['subjects' => $this->subjects($enrollment)],
            StudentPortalPage::Ledger => $this->ledgerData($student, $enrollment),
            StudentPortalPage::PeriodicDues => ['dues' => $enrollment->assessment ? $this->installments->schedule($this->ledger->account($enrollment)) : null],
            StudentPortalPage::Checklist => ['checklist' => $this->checklist($student, $enrollments)],
            StudentPortalPage::ClassAssignment => ['assignments' => $this->assignments($enrollment)],
            StudentPortalPage::ClassAttendance => ['attendance' => $this->classAttendance($enrollment)],
            StudentPortalPage::CampusAttendance => ['punches' => BiometricPunch::query()
                ->whereRelation('enrollment', 'student_id', $student->id)->latest('punched_at')->latest('id')->paginate(25)->withQueryString()],
            StudentPortalPage::Awards => ['records' => $this->records($student, [FacultyPage::AcademicAchievements, FacultyPage::NonAcademicAchievements])],
            StudentPortalPage::Fieldwork => ['records' => $this->records($student, [FacultyPage::Fieldwork])],
            StudentPortalPage::Grades => $this->grades($enrollment),
        };
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return array<string, mixed>
     */
    private function checklist(Student $student, Collection $enrollments): array
    {
        $enrollments = $enrollments->toBase()->reject(fn (Enrollment $record): bool => $record->status === EnrollmentStatus::Withdrawn);
        $attempts = $this->checklistAttempts($enrollments);
        $checklist = $this->checklists->build($student, visibleAttempts: $attempts);
        $curriculum = $checklist['curriculum'];
        $latest = $enrollments->first();
        $level = $student->gradeLevel ?? $latest?->gradeLevel;
        $program = $student->program ?? $latest?->program;
        $department = $curriculum?->department ?? $program?->department ?? $level?->department;
        $usesPoints = $department?->usesPointScale() ?? false;
        $departmentAttempts = $attempts->filter(fn (EnrollmentSubject $line): bool => $line->enrollment->gradeLevel->department === $department);
        $graded = $departmentAttempts->filter(fn (EnrollmentSubject $line): bool => $line->final_grade !== null
            && in_array($line->remark, [SubjectRemark::Passed, SubjectRemark::Failed], true));
        $average = $usesPoints
            ? ReportCardService::weighted($graded->map(fn (EnrollmentSubject $line): array => [
                'grade' => (float) $line->final_grade,
                'units' => $line->unitsEnrolled(),
            ]))
            : $graded->avg('final_grade');

        return [
            ...$checklist,
            'course' => $curriculum?->program_title ?: ($program?->name ?? $department?->getLabel()),
            'year' => $level?->name,
            'units_taken' => $departmentAttempts->sum(fn (EnrollmentSubject $line): float => $line->unitsEnrolled()),
            'average' => $average,
            'uses_points' => $usesPoints,
        ];
    }

    /** @return array<string, mixed> */
    private function ledgerData(Student $student, Enrollment $enrollment): array
    {
        $opening = $this->ledger->oldAccounts($student, $enrollment->term);

        return [
            'opening' => $opening,
            'entries' => $this->ledger->entries($enrollment, $opening),
            'balance' => $opening + $this->ledger->balance($enrollment),
        ];
    }

    /** @return Collection<int, EnrollmentSubject> */
    private function subjects(Enrollment $enrollment): Collection
    {
        $enrollment->loadMissing(['subjects.subject', 'subjects.section']);

        return $enrollment->subjects->reject(fn (EnrollmentSubject $line): bool => $line->isDropped() || $line->dropped_on !== null)
            ->each(fn (EnrollmentSubject $line): EnrollmentSubject => $line->setRelation('enrollment', $enrollment))->values();
    }

    /** @return Collection<int, array{line: EnrollmentSubject, meetings: Collection<int, ClassSchedule>}> */
    private function assignments(Enrollment $enrollment): Collection
    {
        $subjects = $this->subjects($enrollment);
        $meetings = ClassSchedule::query()->with(['instructor', 'room'])
            ->where('term_id', $enrollment->term_id)
            ->whereIn('section_id', $subjects->map(fn (EnrollmentSubject $line): ?int => $line->effectiveSectionId())->filter()->unique())
            ->whereIn('subject_id', $subjects->pluck('subject_id')->unique())
            ->orderBy('time_from')->get()->groupBy('subject_id');

        return $subjects->map(fn (EnrollmentSubject $line): array => [
            'line' => $line,
            'meetings' => $meetings->get($line->subject_id, collect())
                ->filter(fn (ClassSchedule $class): bool => $class->section_id === $line->effectiveSectionId()
                    && ($line->part === null || $class->component->value === $line->part)
                    && ($line->term === null || $class->subject_term === null || $class->subject_term === $line->term)),
        ]);
    }

    private function classAttendance(Enrollment $enrollment): LengthAwarePaginator
    {
        $attendance = FacultyAttendance::query()
            ->join('enrollment_subjects', 'enrollment_subjects.id', '=', 'faculty_attendance.enrollment_subject_id')
            ->where('enrollment_subjects.enrollment_id', $enrollment->id);
        $attendanceDate = 'date(faculty_attendance.attendance_date)';
        $days = (clone $attendance)
            ->selectRaw("{$attendanceDate} as attendance_day")
            ->groupByRaw($attendanceDate)
            ->orderByDesc('attendance_day')
            ->paginate(25)
            ->withQueryString();

        if ($days->isEmpty()) {
            return $days;
        }

        $marks = $attendance
            ->join('subjects', 'subjects.id', '=', 'enrollment_subjects.subject_id')
            ->join('class_schedules', 'class_schedules.id', '=', 'faculty_attendance.class_schedule_id')
            ->whereIn(DB::raw($attendanceDate), $days->getCollection()->pluck('attendance_day'))
            ->select('faculty_attendance.status', 'subjects.code', 'subjects.name', 'class_schedules.component', 'class_schedules.time_from', 'class_schedules.time_to')
            ->selectRaw("{$attendanceDate} as attendance_day")
            ->withCasts(['component' => ClassComponent::class])
            ->orderBy('subjects.code')
            ->orderBy('class_schedules.time_from')
            ->orderBy('faculty_attendance.id')
            ->get()
            ->groupBy('attendance_day');

        return $days->through(fn (FacultyAttendance $day): array => [
            'date' => Carbon::parse($day->attendance_day),
            'marks' => $marks->get($day->attendance_day, collect()),
        ]);
    }

    /**
     * @param  list<FacultyPage>  $kinds
     * @return Collection<int, FacultyRecord>
     */
    private function records(Student $student, array $kinds): Collection
    {
        return FacultyRecord::query()->where('student_id', $student->id)->whereIn('kind', $kinds)
            ->with('classSchedule.subject')->latest('recorded_on')->latest('id')->get();
    }

    /** @return array<string, mixed> */
    private function grades(Enrollment $enrollment): array
    {
        $subjects = $this->subjects($enrollment);
        $verified = $this->visibleGrades($enrollment, requireRelease: false);
        $byLine = $verified->keyBy('line.id');

        return [
            'periods' => $this->grading->periods($enrollment->gradeLevel->department, $enrollment->term->school_year_id),
            'grades' => $subjects->map(fn (EnrollmentSubject $line): array => [
                'subject' => $line->subject,
                'periods' => $byLine->get($line->id)['grades'] ?? [],
                'final' => $byLine->get($line->id)['final'] ?? null,
                'remark' => $byLine->get($line->id)['remark'] ?? null,
            ]),
            'hasGrades' => $verified->contains(fn (array $row): bool => $row['grades'] !== [] || $row['final'] !== null || $row['remark'] !== null),
        ];
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return Collection<int, EnrollmentSubject>
     */
    private function checklistAttempts(Collection $enrollments): Collection
    {
        return $enrollments->flatMap(function (Enrollment $enrollment): Collection {
            $subjects = $this->subjects($enrollment);
            $released = $this->visibleGrades($enrollment)->keyBy('line.id');

            return $subjects->map(function (EnrollmentSubject $line) use ($released): EnrollmentSubject {
                $visible = clone $line;
                $result = $released->get($line->id);

                return $visible->fill(['final_grade' => $result['final'] ?? null, 'remark' => $result['remark'] ?? null])
                    ->unsetRelation('grades');
            });
        });
    }

    /** @return Collection<int, array{line: EnrollmentSubject, grades: array<string, float>, final: ?float, remark: ?SubjectRemark}> */
    private function visibleGrades(Enrollment $enrollment, bool $requireRelease = true): Collection
    {
        $this->hasGradeSheets ??= Schema::hasTable('grade_sheets');
        if ($requireRelease) {
            $this->hasGradeRelease ??= Schema::hasTable('grade_releases');
        }

        return $this->hasGradeSheets && (! $requireRelease || $this->hasGradeRelease) && $enrollment->status !== EnrollmentStatus::Withdrawn
            ? $this->gradeSheets->visibleGrades($enrollment, $requireRelease)
            : collect();
    }
}
