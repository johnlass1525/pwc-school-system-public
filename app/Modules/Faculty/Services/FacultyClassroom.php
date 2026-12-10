<?php

namespace App\Modules\Faculty\Services;

use App\Models\User;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Models\FacultyAttendance;
use App\Modules\Faculty\Models\FacultyRecord;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\GradingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FacultyClassroom
{
    public function __construct(private GradingService $grading) {}

    /** @return Builder<ClassSchedule> */
    public function classes(User $teacher): Builder
    {
        abort_unless($teacher->canAccessFacultyPortal(), 403);

        return ClassSchedule::query()->where('instructor_id', $teacher->employee()->active()->value('id') ?? 0);
    }

    public function classLabel(ClassSchedule $class): string
    {
        $subjectTerm = $class->subject_term ? ' · '.$class->subject_term->getLabel() : '';

        return "{$class->subject->code} {$class->subject->name} · {$class->section->name} · {$class->term->name}{$subjectTerm} · {$class->component->getLabel()} {$class->schedule_text}";
    }

    /** @return Builder<EnrollmentSubject> */
    public function roster(ClassSchedule $class, bool $enrolledOnly = false): Builder
    {
        return EnrollmentSubject::query()->select('enrollment_subjects.*')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.term_id', $class->term_id)
            ->whereNull('enrollments.deleted_at')
            ->whereNull('students.deleted_at')
            ->whereIn('enrollments.status', $enrolledOnly ? [EnrollmentStatus::Enrolled] : [EnrollmentStatus::Enrolled, EnrollmentStatus::Completed])
            ->where('enrollment_subjects.subject_id', $class->subject_id)
            ->whereRaw('COALESCE(enrollment_subjects.section_id, enrollments.section_id) = ?', [$class->section_id])
            ->whereNull('enrollment_subjects.dropped_on')
            ->where(fn (Builder $subjects): Builder => $subjects->whereNull('enrollment_subjects.remark')
                ->orWhereNotIn('enrollment_subjects.remark', SubjectRemark::dropped()))
            ->when($class->subject_term, fn (Builder $subjects): Builder => $subjects
                ->where(fn (Builder $terms): Builder => $terms->whereNull('enrollment_subjects.term')
                    ->orWhere('enrollment_subjects.term', $class->subject_term)))
            ->where(fn (Builder $parts): Builder => $parts->whereNull('enrollment_subjects.part')
                ->orWhere('enrollment_subjects.part', $class->component->value))
            ->orderBy('students.last_name')->orderBy('students.first_name')->orderBy('enrollment_subjects.id')
            ->with('enrollment.student');
    }

    /** @return Builder<FacultyRecord> */
    public function records(User $teacher, FacultyPage $kind): Builder
    {
        return FacultyRecord::query()->where('kind', $kind)
            ->whereIn('class_schedule_id', $this->classes($teacher)->select('id'));
    }

    /** @param array{title: string, recorded_on: string, ends_on?: ?string, details: string} $data */
    public function createRecord(User $teacher, int $classId, FacultyPage $kind, ?int $subjectId, array $data): void
    {
        DB::transaction(function () use ($teacher, $classId, $kind, $subjectId, $data): void {
            $class = $this->classes($teacher)->lockForUpdate()->findOrFail($classId);
            $subject = $kind->selectsStudent() ? $this->roster($class)->lockForUpdate()->findOrFail($subjectId) : null;

            FacultyRecord::query()->create([
                ...$data,
                'class_schedule_id' => $class->id,
                'enrollment_subject_id' => $subject?->id,
                'student_id' => $subject?->enrollment->student_id,
                'kind' => $kind,
                'created_by' => $teacher->id,
            ]);
        }, attempts: 3);
    }

    /** @param array{title: string, recorded_on: string, ends_on?: ?string, details: string} $data */
    public function updateRecord(User $teacher, FacultyPage $kind, FacultyRecord $record, array $data): void
    {
        DB::transaction(function () use ($teacher, $kind, $record, $data): void {
            $this->classes($teacher)->lockForUpdate()->findOrFail($record->class_schedule_id);
            $this->records($teacher, $kind)->lockForUpdate()->findOrFail($record->id)->update($data);
        }, attempts: 3);
    }

    public function archiveRecord(User $teacher, FacultyPage $kind, FacultyRecord $record): void
    {
        DB::transaction(function () use ($teacher, $kind, $record): void {
            $this->classes($teacher)->lockForUpdate()->findOrFail($record->class_schedule_id);
            $this->records($teacher, $kind)->lockForUpdate()->findOrFail($record->id)->delete();
        }, attempts: 3);
    }

    /** @param array<int, ?string> $marks */
    public function saveAttendance(User $teacher, int $classId, string $date, array $marks): void
    {
        DB::transaction(function () use ($teacher, $classId, $date, $marks): void {
            $class = $this->classes($teacher)->lockForUpdate()->findOrFail($classId);
            $roster = $this->roster($class, enrolledOnly: true)->lockForUpdate()->get()->keyBy('id');
            foreach ($marks as $subjectId => $status) {
                if (blank($status)) {
                    continue;
                }

                if (! $roster->has($subjectId) || ! isset(FacultyAttendance::STATUSES[$status])) {
                    throw ValidationException::withMessages(['attendance_date' => 'Reload the class roster and check the attendance statuses.']);
                }

                $mark = FacultyAttendance::query()->firstOrNew([
                    'class_schedule_id' => $class->id, 'enrollment_subject_id' => $subjectId, 'attendance_date' => $date,
                ]);
                if ($mark->status !== $status) {
                    $mark->fill(['recorded_by' => $teacher->id, 'status' => $status])->save();
                }
            }
        }, attempts: 3);
    }

    public function saveGrade(User $teacher, int $classId, int $subjectId, string $period, string $grade, ?string $reason): void
    {
        DB::transaction(function () use ($teacher, $classId, $subjectId, $period, $grade, $reason): void {
            $class = $this->classes($teacher)->lockForUpdate()->findOrFail($classId);
            $subject = $this->roster($class, enrolledOnly: true)->lockForUpdate()->findOrFail($subjectId);
            $this->grading->encode($subject, $period, $grade, $teacher, $reason);
        }, attempts: 3);
    }

    /**
     * Save the period grades typed in the Grade Sheets roster together: blank or unchanged ones are skipped, and if
     * one is refused nothing of the save is kept (the error names the row, "grades.<line id>").
     *
     * @param  array<int|string, mixed>  $grades  by subject line id
     * @return int grades saved
     *
     * @throws ValidationException
     */
    public function saveGrades(User $teacher, int $classId, string $period, array $grades, ?string $reason): int
    {
        return DB::transaction(function () use ($teacher, $classId, $period, $grades, $reason): int {
            $class = $this->classes($teacher)->lockForUpdate()->findOrFail($classId);
            $saved = 0;
            foreach ($this->roster($class, enrolledOnly: true)->with(['grades', 'enrollment.student'])->get() as $line) {
                $value = trim((string) ($grades[$line->id] ?? ''));
                $old = $line->gradeFor($period)?->grade;
                if ($value === '' || ($old !== null && (float) $old === (float) $value)) {
                    continue;
                }
                try {
                    $this->grading->encode($line, $period, $value, $teacher, $old !== null ? $reason : null);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(["grades.{$line->id}" => "{$line->enrollment->student->full_name}: ".collect($e->errors())->flatten()->first()]);
                }
                $saved++;
            }

            return $saved;
        }, attempts: 3);
    }
}
