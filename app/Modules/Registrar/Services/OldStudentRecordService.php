<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Old Student Data Mgmt (old system's GRADE-SHEET ENCODING): final grades of terms taken before this system. Each term
 * becomes a completed enrollment marked is_old_record (school year and semester created when missing), with its
 * subjects' final grades and remarks, so the checklist, transcript and graduation check count them.
 */
class OldStudentRecordService
{
    /** Remark chosen instead of a grade. */
    public const REMARKS = ['incomplete' => 'INC', 'dropped' => 'Dropped'];

    /**
     * The term of an old school year ("2015-2016"), created (closed, June to May) when it isn't in the system yet.
     *
     * @throws ValidationException
     */
    public function term(string $schoolYear, TermType $type): Term
    {
        if (! preg_match('/^(\d{4})\s*-\s*(\d{4})$/', trim($schoolYear), $m) || (int) $m[2] !== (int) $m[1] + 1) {
            throw ValidationException::withMessages(['school_year' => 'Write the school year as 2015-2016.']);
        }

        $year = SchoolYear::query()->firstOrCreate(
            ['name' => "{$m[1]}-{$m[2]}"],
            ['starts_on' => "{$m[1]}-06-01", 'ends_on' => "{$m[2]}-05-31", 'is_current' => false],
        );

        return $year->terms()->firstOrCreate(['type' => $type], ['enrollment_open' => false]);
    }

    /**
     * Save a term's old grades. Each row: subject_id (or code, name and units for a subject not in the system, added
     * to Subject Maintenance as inactive), grade (the department's scale) or remark ("incomplete" / "dropped").
     * Rows without a grade or remark are skipped; a subject already in the term is updated.
     *
     * @param  array{school_year: string, semester: string|TermType, grade_level_id: int, program_id?: ?int, curriculum_id?: ?int}  $term
     * @param  list<array<string, mixed>>  $rows
     * @return int subjects saved
     *
     * @throws ValidationException
     */
    public function save(Student $student, array $term, array $rows): int
    {
        $level = GradeLevel::query()->findOrFail($term['grade_level_id']);
        $type = $term['semester'] instanceof TermType ? $term['semester'] : TermType::from($term['semester']);
        $rows = array_values(array_filter($rows, fn (array $row) => filled($row['grade'] ?? null) || filled($row['remark'] ?? null)));
        if ($rows === []) {
            throw ValidationException::withMessages(['rows' => 'Enter at least one grade.']);
        }
        foreach ($rows as $i => $row) {
            $this->assertGrade($level, $row, $i);
        }

        return DB::transaction(function () use ($student, $term, $rows, $level, $type) {
            $schoolTerm = $this->term($term['school_year'], $type);
            $enrollment = Enrollment::query()->where('student_id', $student->id)->where('term_id', $schoolTerm->id)->first();
            if ($enrollment && ! $enrollment->is_old_record) {
                throw ValidationException::withMessages(['school_year' => "{$student->full_name} is enrolled in {$schoolTerm->name} in this system; encode those grades on Grade Sheets."]);
            }
            $enrollment ??= Enrollment::query()->create([
                'student_id' => $student->id,
                'term_id' => $schoolTerm->id,
                'grade_level_id' => $level->id,
                'program_id' => $term['program_id'] ?? null,
                'curriculum_id' => $term['curriculum_id'] ?? null,
                'status' => EnrollmentStatus::Completed,
                'is_old_record' => true,
                'remarks' => 'Old student record',
            ]);

            foreach ($rows as $row) {
                $subject = $this->subject($row, $level);
                $line = EnrollmentSubject::query()->firstOrNew(['enrollment_id' => $enrollment->id, 'subject_id' => $subject->id]);
                $line->fill($this->result($level, $row))->save();
            }

            return count($rows);
        });
    }

    /** Remove one old grade (audited); the term goes too once it has no subject left. */
    public function remove(EnrollmentSubject $line): void
    {
        $enrollment = $line->enrollment;
        if (! $enrollment?->is_old_record) {
            throw ValidationException::withMessages(['line' => 'Only old student records can be removed here.']);
        }

        DB::transaction(function () use ($line, $enrollment) {
            $line->delete();
            if (! $enrollment->subjects()->exists()) {
                $enrollment->delete();
            }
        });
    }

    /** @param  array<string, mixed>  $row */
    private function subject(array $row, GradeLevel $level): Subject
    {
        if (filled($row['subject_id'] ?? null)) {
            return Subject::query()->withTrashed()->findOrFail($row['subject_id']);
        }

        $code = strtoupper(trim((string) ($row['code'] ?? '')));

        return Subject::query()->withTrashed()->where('code', $code)->first()
            ?? Subject::query()->create([
                'code' => $code,
                'name' => trim((string) $row['name']),
                'department' => $level->department,
                'units' => (float) ($row['units'] ?? 0),
                'lec_units' => (float) ($row['units'] ?? 0),
                'is_active' => false,
            ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{final_grade: ?float, final_percentage: null, remark: SubjectRemark}
     */
    private function result(GradeLevel $level, array $row): array
    {
        $remark = $row['remark'] ?? null;
        if (filled($remark)) {
            return ['final_grade' => null, 'final_percentage' => null, 'remark' => $remark === 'dropped' ? SubjectRemark::Dropped : SubjectRemark::Incomplete];
        }
        $grade = round((float) $row['grade'], 2);

        return [
            'final_grade' => $grade,
            'final_percentage' => null,
            'remark' => app(GradingService::class)->passes($level->department, $grade) ? SubjectRemark::Passed : SubjectRemark::Failed,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     *
     * @throws ValidationException
     */
    public function assertGrade(GradeLevel $level, array $row, int $index): void
    {
        if (blank($row['subject_id'] ?? null) && (blank($row['code'] ?? null) || blank($row['name'] ?? null))) {
            throw ValidationException::withMessages(["rows.{$index}.code" => 'Give the subject code and title.']);
        }
        if (filled($row['remark'] ?? null)) {
            if (! array_key_exists($row['remark'], self::REMARKS)) {
                throw ValidationException::withMessages(["rows.{$index}.remark" => 'Choose INC or Dropped, or enter a grade.']);
            }

            return;
        }
        if (! is_numeric($row['grade'])) {
            throw ValidationException::withMessages(["rows.{$index}.grade" => 'The grade must be a number.']);
        }

        $grade = round((float) $row['grade'], 2);
        if ($level->department->usesPointScale()) {
            $scale = array_map('floatval', config('grading.points_scale'));
            if (! in_array($grade, $scale, true)) {
                throw ValidationException::withMessages(["rows.{$index}.grade" => 'College grades are one of: '.implode(', ', array_map(fn ($s) => number_format($s, 2), $scale)).'.']);
            }

            return;
        }
        $min = (float) config('grading.percentage_min');
        if ($grade < $min || $grade > 100) {
            throw ValidationException::withMessages(["rows.{$index}.grade" => "Grades are from {$min} to 100."]);
        }
    }
}
