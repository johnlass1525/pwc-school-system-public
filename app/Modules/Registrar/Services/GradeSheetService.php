<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeModification;
use App\Modules\Registrar\Models\GradeRelease;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registrar > Grades. A grade sheet is one grading period of one subject of one section in a term. Teachers encode
 * and submit it; the registrar verifies it (or returns it with the reason) and releases the period to the students
 * of a department. Students see verified period grades in Grading Per Exam Period. The checklist also requires release.
 * Submitted and verified sheets can't be re-encoded: the registrar returns them, or
 * changes a grade on Grade Modification (logged with the reason).
 */
class GradeSheetService
{
    public function __construct(private GradingService $grading) {}

    /** The signed-in teacher's employee record (active), whose classes are set on Class programs. */
    public function instructorId(?User $user): ?int
    {
        return $user?->employee()->active()->value('id');
    }

    /** Registrar staff who verify grades see every class (read-only unless they teach it). */
    public function seesAllClasses(?User $user): bool
    {
        return (bool) $user?->can('registrar.verify_grades');
    }

    /**
     * Only the instructor assigned to the class (a Class programs schedule of the subject in the section this term)
     * encodes, changes and submits its grades, as on the faculty portal.
     */
    public function teaches(?User $user, int|string|null $termId, int|string|null $sectionId, int|string|null $subjectId): bool
    {
        $instructorId = $this->instructorId($user);

        return $instructorId !== null && $termId && $sectionId && $subjectId && ClassSchedule::query()
            ->where(['term_id' => $termId, 'section_id' => $sectionId, 'subject_id' => $subjectId, 'instructor_id' => $instructorId])
            ->exists();
    }

    /**
     * Class schedules of the term the user may open on Grade Sheets / the final report: all for grade verifiers, else
     * the ones they teach.
     *
     * @return Builder<ClassSchedule>
     */
    public function classesFor(?User $user, int|string $termId): Builder
    {
        return ClassSchedule::query()->where('term_id', $termId)
            ->unless($this->seesAllClasses($user), fn (Builder $q) => $q->where('instructor_id', $this->instructorId($user) ?? 0));
    }

    /**
     * The user's own classes of the term (Class programs schedules where their active employee record is the
     * instructor), whatever their role: the Grade Sheets lists, as on the faculty portal.
     *
     * @return Builder<ClassSchedule>
     */
    public function ownClasses(?User $user, int|string $termId): Builder
    {
        return ClassSchedule::query()->where('term_id', $termId)->where('instructor_id', $this->instructorId($user) ?? 0);
    }

    /** @throws ValidationException when the user is not the class's assigned instructor */
    public function assertTeaches(?User $user, GradeSheet $sheet): void
    {
        if (! $this->teaches($user, $sheet->term_id, $sheet->section_id, $sheet->subject_id)) {
            throw ValidationException::withMessages(['sheet' => 'Only the instructor assigned to this class can encode, change or submit its grades.']);
        }
    }

    /** The sheet a subject line's period grade belongs to (none when the student has no section for it). */
    public function sheetFor(EnrollmentSubject $line, string $period, bool $lockForUpdate = false): ?GradeSheet
    {
        $sectionId = $line->effectiveSectionId();

        return $sectionId ? $this->periodSheet($line->enrollment->term_id, $sectionId, $line->subject_id, $period)
            ->when($lockForUpdate, fn (Builder $sheet): Builder => $sheet->lockForUpdate())->first() : null;
    }

    public function sheetForClass(ClassSchedule $class, string $period): ?GradeSheet
    {
        return $this->periodSheet($class->term_id, $class->section_id, $class->subject_id, $period)->first();
    }

    /** @return Builder<GradeSheet> */
    private function periodSheet(int $termId, int $sectionId, int $subjectId, string $period): Builder
    {
        return GradeSheet::query()->where([
            'term_id' => $termId, 'section_id' => $sectionId, 'subject_id' => $subjectId, 'period' => $period,
        ]);
    }

    /** Called when a grade is encoded: the class's sheet exists from its first grade on (as Encoded). */
    public function touch(EnrollmentSubject $line, string $period): void
    {
        if ($sectionId = $line->effectiveSectionId()) {
            GradeSheet::query()->firstOrCreate([
                'term_id' => $line->enrollment->term_id, 'section_id' => $sectionId, 'subject_id' => $line->subject_id, 'period' => $period,
            ]);
        }
    }

    /**
     * Refuse encoding into a verified sheet (a submitted one can still be corrected until it is verified).
     *
     * @throws ValidationException
     */
    public function assertEditable(EnrollmentSubject $line, string $period, bool $lockForUpdate = false): void
    {
        $sheet = $this->sheetFor($line, $period, $lockForUpdate);
        if ($sheet?->status->isLocked()) {
            throw ValidationException::withMessages(['grade' => "The {$line->subject->code} grade sheet is {$sheet->status->getLabel()}: change the grade on Grades > Grade Modification."]);
        }
    }

    /**
     * Students of the class: enrolled, subject not dropped, taken in the sheet's section (their own section for the
     * subject, else their enrollment's), boys first then by name.
     *
     * @return Collection<int, EnrollmentSubject>
     */
    public function lines(GradeSheet $sheet): Collection
    {
        return $this->classLines($sheet->term_id, $sheet->section_id, $sheet->subject_id)->get();
    }

    /**
     * The students of a class (see lines()), as a query for tables.
     *
     * @return Builder<EnrollmentSubject>
     */
    public function classLines(int|string $termId, int|string $sectionId, int|string $subjectId): Builder
    {
        return EnrollmentSubject::query()
            ->select('enrollment_subjects.*')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.term_id', $termId)
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->whereNull('enrollments.deleted_at')
            ->where('enrollment_subjects.subject_id', $subjectId)
            ->where(fn (Builder $q) => $q->where('enrollment_subjects.section_id', $sectionId)
                ->orWhere(fn (Builder $q) => $q->whereNull('enrollment_subjects.section_id')->where('enrollments.section_id', $sectionId)))
            ->where(fn (Builder $q) => $q->whereNull('enrollment_subjects.remark')->orWhereNotIn('enrollment_subjects.remark', SubjectRemark::dropped()))
            ->orderByDesc('students.sex')->orderBy('students.last_name')->orderBy('students.first_name')
            ->with(['enrollment.student', 'enrollment.program', 'enrollment.gradeLevel', 'subject', 'grades']);
    }

    /** @return array{students: int, graded: int, missing: int} students, graded this period (INC counts), not yet */
    public function counts(GradeSheet $sheet): array
    {
        $lines = $this->lines($sheet);
        $graded = $lines->filter(fn (EnrollmentSubject $l) => $l->remark === SubjectRemark::Incomplete
            || $l->grades->contains('period', $sheet->period))->count();

        return ['students' => $lines->count(), 'graded' => $graded, 'missing' => $lines->count() - $graded];
    }

    /** The instructor of the class (Class programs), if any. */
    /**
     * The class's schedules on Class programs (a lecture and a laboratory are two), for the faculty-style class panel.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, ClassSchedule>
     */
    public function classSchedules(int|string $termId, int|string $sectionId, int|string $subjectId): \Illuminate\Database\Eloquent\Collection
    {
        return ClassSchedule::query()->with(['instructor', 'room'])
            ->where(['term_id' => $termId, 'section_id' => $sectionId, 'subject_id' => $subjectId])
            ->orderBy('component')->orderBy('id')->get();
    }

    public function instructor(GradeSheet $sheet): ?string
    {
        return ClassSchedule::query()->with('instructor')
            ->where(['term_id' => $sheet->term_id, 'section_id' => $sheet->section_id, 'subject_id' => $sheet->subject_id])
            ->whereNotNull('instructor_id')->first()?->instructor?->full_name;
    }

    /** The label of the sheet's grading period ("Prelim", "1st Quarter"). */
    public function periodLabel(GradeSheet $sheet): string
    {
        $sheet->loadMissing('section.gradeLevel');

        return $this->grading->periods($sheet->section->gradeLevel->department, $sheet->section->school_year_id)[$sheet->period] ?? $sheet->period;
    }

    /**
     * Every grading period's sheet of the sheet's class (one subject of one section in the term), created as Encoded
     * when missing. The class is submitted, verified, returned and unverified as one: all its periods together.
     *
     * @return Collection<string, GradeSheet> keyed by period, in period order
     */
    public function classSheets(GradeSheet $sheet): Collection
    {
        $sheet->loadMissing('section.gradeLevel');
        $periods = array_keys($this->grading->periods($sheet->section->gradeLevel->department, $sheet->section->school_year_id));

        return collect($periods)->mapWithKeys(fn (string $period) => [$period => $period === $sheet->period ? $sheet : GradeSheet::query()->firstOrCreate([
            'term_id' => $sheet->term_id, 'section_id' => $sheet->section_id, 'subject_id' => $sheet->subject_id, 'period' => $period,
        ])]);
    }

    /**
     * The status of the class as a whole: its periods' sheets share it (the lowest one if they ever differ).
     */
    public function classStatus(GradeSheet $sheet): GradeSheetStatus
    {
        $statuses = GradeSheet::query()->where(['term_id' => $sheet->term_id, 'section_id' => $sheet->section_id, 'subject_id' => $sheet->subject_id])
            ->pluck('status');

        foreach ([GradeSheetStatus::Returned, GradeSheetStatus::Encoded, GradeSheetStatus::Submitted] as $status) {
            if ($statuses->contains($status)) {
                return $status;
            }
        }

        return $statuses->isEmpty() ? GradeSheetStatus::Encoded : GradeSheetStatus::Verified;
    }

    /**
     * The teacher hands in the class's grades: every period of every student must be encoded (INC counts). All the
     * periods are submitted together; the teacher can still correct them until the registrar verifies them. Submitting
     * a class already for verification changes nothing.
     *
     * @throws ValidationException
     */
    public function submit(GradeSheet $sheet, ?User $by): GradeSheet
    {
        $status = $this->classStatus($sheet);
        if ($status === GradeSheetStatus::Submitted) {
            return $sheet;
        }
        if ($status->isLocked()) {
            throw ValidationException::withMessages(['sheet' => "This grade sheet is already {$status->getLabel()}."]);
        }
        $this->assertAllPeriodsGraded($sheet);

        DB::transaction(fn () => $this->classSheets($sheet)->each(fn (GradeSheet $period) => $period->update([
            'status' => GradeSheetStatus::Submitted, 'submitted_by' => $by?->id, 'submitted_at' => now(), 'return_reason' => null,
        ])));

        return $sheet->refresh();
    }

    /**
     * The registrar verifies the class's grades: all its periods at once, once every period of every student is
     * encoded (INC counts).
     *
     * @throws ValidationException
     */
    public function verify(GradeSheet $sheet, ?User $by): GradeSheet
    {
        if ($this->classStatus($sheet) === GradeSheetStatus::Verified) {
            return $sheet;
        }
        $this->assertAllPeriodsGraded($sheet);

        DB::transaction(fn () => $this->classSheets($sheet)->each(fn (GradeSheet $period) => $period->update([
            'status' => GradeSheetStatus::Verified, 'verified_by' => $by?->id, 'verified_at' => now(), 'return_reason' => null,
            'submitted_by' => $period->submitted_by ?? $by?->id, 'submitted_at' => $period->submitted_at ?? now(),
        ])));

        return $sheet->refresh();
    }

    /**
     * Send the class's grades (all periods) back to the teacher to correct, with the reason; verified grades are no
     * longer shown to students.
     *
     * @throws ValidationException
     */
    public function returnToTeacher(GradeSheet $sheet, string $reason): GradeSheet
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['return_reason' => 'Give the reason for returning the grade sheet.']);
        }

        DB::transaction(fn () => $this->classSheets($sheet)->each(fn (GradeSheet $period) => $period->update([
            'status' => GradeSheetStatus::Returned, 'return_reason' => $reason, 'verified_by' => null, 'verified_at' => null,
        ])));

        return $sheet->refresh();
    }

    /**
     * Remove the registrar's verification (old system: Delete, "Click to Remove VERIFICATION of grade sheet") of the
     * class, all periods: back to For verification, students no longer see it, and it can be verified or returned
     * again. Audited.
     *
     * @throws ValidationException when the class isn't verified
     */
    public function removeVerification(GradeSheet $sheet): GradeSheet
    {
        if ($this->classStatus($sheet) !== GradeSheetStatus::Verified) {
            throw ValidationException::withMessages(['sheet' => 'This grade sheet is not verified.']);
        }

        DB::transaction(fn () => $this->classSheets($sheet)->each(fn (GradeSheet $period) => $period->update([
            'status' => GradeSheetStatus::Submitted, 'verified_by' => null, 'verified_at' => null,
        ])));

        return $sheet->refresh();
    }

    /**
     * Students of the class still without a grade, per period (INC counts as graded). The class is submitted and
     * verified only when this is empty.
     *
     * @param  array<int, mixed>  $pending  grades typed for $pendingPeriod but not saved yet, by subject line id
     * @return array<string, int> period label => students without a grade for it
     */
    public function missingPeriodGrades(GradeSheet $sheet, array $pending = [], ?string $pendingPeriod = null): array
    {
        $sheet->loadMissing('section.gradeLevel');
        $department = $sheet->section->gradeLevel->department;
        $lines = $this->lines($sheet)->reject(fn (EnrollmentSubject $l) => $l->remark === SubjectRemark::Incomplete);
        $missing = [];
        foreach ($this->grading->periods($department, $sheet->section->school_year_id) as $period => $label) {
            $count = $lines->reject(fn (EnrollmentSubject $l) => $l->grades->contains('period', $period)
                || ($period === $pendingPeriod && filled($pending[$l->id] ?? null)))->count();
            if ($count > 0) {
                $missing[$label] = $count;
            }
        }

        return $missing;
    }

    /** @throws ValidationException when the class has no students or isn't graded for every period yet */
    private function assertAllPeriodsGraded(GradeSheet $sheet): void
    {
        if ($this->lines($sheet)->isEmpty()) {
            throw ValidationException::withMessages(['sheet' => 'No enrolled students take this subject in this section.']);
        }
        $missing = $this->missingPeriodGrades($sheet);
        if ($missing !== []) {
            $list = collect($missing)->map(fn (int $count, string $label) => "{$label} ({$count} student(s))")->implode(', ');
            throw ValidationException::withMessages(['sheet' => "Every period's grades must be encoded first. Still missing: {$list}."]);
        }
    }

    /**
     * Grade Sheets Final Report of a class (one subject of one section): every student's period grades, final grade
     * and remark, with each period's sheet status, the instructor and the signatories.
     *
     * @return array<string, mixed>
     */
    public function finalReport(Term $term, Section $section, Subject $subject): array
    {
        $section->loadMissing(['gradeLevel', 'program']);
        $term->loadMissing('schoolYear');
        $department = $section->gradeLevel->department;
        $periods = $this->grading->periods($department, $section->school_year_id);
        $sheets = GradeSheet::query()->where(['term_id' => $term->id, 'section_id' => $section->id, 'subject_id' => $subject->id])->get()->keyBy('period');
        $class = new GradeSheet(['term_id' => $term->id, 'section_id' => $section->id, 'subject_id' => $subject->id, 'period' => (string) array_key_first($periods)]);

        return [
            'term' => $term,
            'section' => $section,
            'subject' => $subject,
            'department' => $department,
            'usesPoints' => $department->usesPointScale(),
            'periods' => $periods,
            'statuses' => collect($periods)->map(fn (string $label, string $key) => $sheets[$key]->status ?? null)->all(),
            'instructor' => $this->instructor($class),
            'rows' => $this->lines($class)->map(fn (EnrollmentSubject $line) => [
                'student' => $line->enrollment->student,
                'grades' => collect($periods)->map(fn (string $label, string $key) => ($g = $line->grades->firstWhere('period', $key)) ? (float) $g->grade : null)->all(),
                'final' => $line->final_grade !== null ? (float) $line->final_grade : null,
                'percentage' => $line->final_percentage !== null ? (float) $line->final_percentage : null,
                'remark' => $line->remark?->getLabel(),
            ])->values(),
            'sign' => app(SignatoryService::class)->for($department),
            // For the printed grade sheet (the faculty portal's format).
            'roster' => $this->lines($class),
            'schedules' => $this->classSchedules($term->id, $section->id, $subject->id),
            'equivalents' => $this->grading->gradeEquivalents($department, $section->school_year_id),
        ];
    }

    /**
     * The printable Grade Sheet, in the faculty portal's format (Grades Sheets Final Report > Print): landscape, the
     * class details, the roster with each period and the final grade, the grade equivalents and signatures, and the
     * registrar's "Received" lines, under the school's logo.
     */
    public function finalReportPdf(Term $term, Section $section, Subject $subject): DomPdf
    {
        $pdf = Pdf::loadView('registrar::pdf.final-grade-sheet', [...$this->finalReport($term, $section, $subject), 'school' => app(DocumentService::class)->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper(config('school.paper', 'letter'), 'landscape');
        $pdf->render();

        $document = $pdf->getDomPDF();
        $canvas = $document->getCanvas();
        $canvas->page_text(28, $canvas->get_height() - 16,
            "{$subject->code} / {$section->name} / {$term->schoolYear->name}  |  Page {PAGE_NUM} of {PAGE_COUNT}",
            $document->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.30, 0.30, 0.30]);

        return $pdf;
    }

    /** Release a term's grading period to the students of a department (only verified sheets show). */
    public function release(Term $term, Department $department, string $period, ?User $by): GradeRelease
    {
        return GradeRelease::query()->firstOrCreate(
            ['term_id' => $term->id, 'department' => $department, 'period' => $period],
            ['released_by' => $by?->id, 'released_at' => now()],
        );
    }

    public function withdrawRelease(Term $term, Department $department, string $period): void
    {
        GradeRelease::query()->where(['term_id' => $term->id, 'department' => $department, 'period' => $period])->first()?->delete();
    }

    public function isReleased(Term|int $term, Department $department, string $period): bool
    {
        return GradeRelease::query()->where(['term_id' => $term instanceof Term ? $term->id : $term, 'department' => $department, 'period' => $period])->exists();
    }

    /**
     * Verified period grades for an enrollment, with release also required when used by the checklist.
     * The final grade and remark are shown once all required periods are visible.
     *
     * @return Collection<int, array{line: EnrollmentSubject, grades: array<string, float>, final: ?float, remark: ?SubjectRemark}>
     */
    public function visibleGrades(Enrollment $enrollment, bool $requireRelease = true): Collection
    {
        $enrollment->loadMissing(['gradeLevel', 'term', 'subjects.subject', 'subjects.grades']);
        $department = $enrollment->gradeLevel->department;
        $periods = array_keys($this->grading->periods($department, $enrollment->term->school_year_id));
        $available = $requireRelease
            ? GradeRelease::query()->where('term_id', $enrollment->term_id)->where('department', $department)->pluck('period')->all()
            : $periods;

        return $enrollment->subjects->reject(fn (EnrollmentSubject $l) => $l->remark?->isDropped())->map(function (EnrollmentSubject $line) use ($periods, $available) {
            $verified = GradeSheet::query()
                ->where(['term_id' => $line->enrollment->term_id, 'section_id' => $line->effectiveSectionId(), 'subject_id' => $line->subject_id])
                ->where('status', GradeSheetStatus::Verified)->pluck('period')->all();
            $shown = array_values(array_intersect($periods, $available, $verified));
            $all = $shown === $periods;

            return [
                'line' => $line,
                'grades' => $line->grades->whereIn('period', $shown)->mapWithKeys(fn ($g) => [$g->period => (float) $g->grade])->all(),
                'final' => $all && $line->final_grade !== null ? (float) $line->final_grade : null,
                'remark' => $all ? $line->remark : null,
            ];
        })->values();
    }

    /**
     * Grade Modification: change a period grade after its sheet was submitted or verified, with the reason and who
     * approved it (logged; the grade is audited too). The final grade is recomputed.
     *
     * @throws ValidationException
     */
    public function modify(EnrollmentSubject $line, string $period, float|string $grade, string $reason, ?string $approvedBy, ?User $by): GradeModification
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason for the grade modification.']);
        }

        return DB::transaction(function () use ($line, $period, $grade, $reason, $approvedBy, $by) {
            $old = $line->grades()->where('period', $period)->value('grade');
            $this->grading->encode($line, $period, $grade, $by, $reason, afterVerification: true);

            return GradeModification::query()->create([
                'enrollment_subject_id' => $line->id, 'period' => $period, 'old_grade' => $old, 'new_grade' => round((float) $grade, 2),
                'reason' => $reason, 'approved_by' => trim((string) $approvedBy) ?: null, 'modified_by' => $by?->id,
            ]);
        });
    }

    /**
     * Grade Modification of several periods of a subject at once (Prelim, Midterm and Final): each changed grade is
     * modified as in modify(), all or none. Blank or unchanged grades are skipped.
     *
     * @param  array<string, mixed>  $grades  period => new grade
     * @return int grades changed
     *
     * @throws ValidationException keyed "grades.<period>" for a refused grade, or "reason"
     */
    public function modifyPeriods(EnrollmentSubject $line, array $grades, string $reason, ?string $approvedBy, ?User $by): int
    {
        return DB::transaction(function () use ($line, $grades, $reason, $approvedBy, $by): int {
            $changed = 0;
            foreach ($grades as $period => $value) {
                $value = trim((string) $value);
                $old = $line->grades()->where('period', $period)->value('grade');
                if ($value === '' || ($old !== null && (float) $old === (float) $value)) {
                    continue;
                }
                try {
                    $this->modify($line, (string) $period, $value, $reason, $approvedBy, $by);
                } catch (ValidationException $e) {
                    $errors = $e->errors();
                    throw ValidationException::withMessages(isset($errors['reason']) ? ['reason' => $errors['reason']]
                        : ["grades.{$period}" => collect($errors)->flatten()->all()]);
                }
                $changed++;
            }

            return $changed;
        });
    }

    /**
     * INC subjects not completed within the deadline (config grading.inc_deadline_months after the term ended).
     *
     * @return Builder<EnrollmentSubject>
     */
    public function overdueIncompletes(?\DateTimeInterface $asOf = null): Builder
    {
        $cutoff = Carbon::instance($asOf ?? now())->subMonths((int) config('grading.inc_deadline_months', 12))->toDateString();

        return EnrollmentSubject::query()
            ->where('remark', SubjectRemark::Incomplete)
            ->whereHas('enrollment.term', fn (Builder $t) => $t->where(fn (Builder $q) => $q->where('ends_on', '<=', $cutoff)
                ->orWhere(fn (Builder $q) => $q->whereNull('ends_on')->whereHas('schoolYear', fn (Builder $y) => $y->where('ends_on', '<=', $cutoff)))));
    }

    /**
     * Convert INC to a failing final grade (5.00 for point grades, the lowest grade for percentages), logged as a grade
     * modification of the final grade.
     *
     * @throws ValidationException
     */
    public function convertIncomplete(EnrollmentSubject $line, string $reason, ?User $by): GradeModification
    {
        if ($line->remark !== SubjectRemark::Incomplete) {
            throw ValidationException::withMessages(['subjects' => "{$line->subject->code} is not INC."]);
        }

        $line->loadMissing('enrollment.gradeLevel');
        $department = $line->enrollment->gradeLevel->department;
        $failing = $department->usesPointScale()
            ? (float) max(config('grading.points_scale'))
            : (float) $this->grading->rulesFor($line)['lowest'];

        return DB::transaction(function () use ($line, $reason, $by, $failing) {
            $line->update(['final_grade' => $failing, 'final_percentage' => null, 'remark' => SubjectRemark::Failed]); // audited

            return GradeModification::query()->create([
                'enrollment_subject_id' => $line->id, 'period' => GradeModification::FINAL, 'old_grade' => null, 'new_grade' => $failing,
                'reason' => trim($reason) ?: 'INC not completed within the deadline', 'modified_by' => $by?->id,
            ]);
        });
    }
}
