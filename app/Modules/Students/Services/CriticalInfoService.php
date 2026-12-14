<?php

namespace App\Modules\Students\Services;

use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\Regularity;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentRecordChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes to a student's school record (not personal data): student ID, entry status,
 * entry information, year level, course/curriculum, regularity.
 * Each change needs a reason and is kept in student_record_changes (plus the model audit log).
 */
class CriticalInfoService
{
    public const STUDENT_NO_PATTERN = '/^[0-9A-Za-z][0-9A-Za-z-]{2,19}$/';

    public function changeStudentNo(Student $student, string $studentNo, string $reason): Student
    {
        $studentNo = strtoupper(trim($studentNo));
        if (! preg_match(self::STUDENT_NO_PATTERN, $studentNo)) {
            throw ValidationException::withMessages(['student_no' => 'Use 3-20 letters, numbers and dashes, e.g. 26-3464-372.']);
        }
        if ($studentNo === $student->student_no) {
            throw ValidationException::withMessages(['student_no' => 'That is already the student ID.']);
        }
        if (Student::withTrashed()->whereKeyNot($student->id)
            ->where(fn ($students) => $students->where('student_no', $studentNo)->orWhere('portal_username', strtolower($studentNo)))->exists()) {
            throw ValidationException::withMessages(['student_no' => "Student ID {$studentNo} is already used by another student."]);
        }

        return $this->apply($student, 'student_no', ['student_no' => $studentNo], $reason, forceFill: true);
    }

    public function changeEntryStatus(Student $student, EntryStatus $status, string $reason): Student
    {
        return $this->apply($student, 'entry_status', ['entry_status' => $status], $reason);
    }

    /**
     * @param  array{admitted_on?: ?string, entry_term_id?: ?int, last_school?: ?string, last_school_year?: ?string, public_school?: bool, previous_course?: ?string, entry_remarks?: ?string}  $data
     */
    public function changeEntryInfo(Student $student, array $data, string $reason): Student
    {
        $keys = ['admitted_on', 'entry_term_id', 'last_school', 'last_school_year', 'previous_course', 'entry_remarks'];
        $values = collect($keys)->mapWithKeys(fn (string $k) => [$k => filled($data[$k] ?? null) ? $data[$k] : null])->all();
        if (array_key_exists('public_school', $data)) {
            $values['public_school'] = (bool) $data['public_school'];
        }

        if ($values['entry_term_id'] && ! Term::query()->whereKey($values['entry_term_id'])->exists()) {
            throw ValidationException::withMessages(['entry_term_id' => 'Unknown school year / semester.']);
        }

        return $this->apply($student, 'entry_info', $values, $reason);
    }

    public function changeYearLevel(Student $student, GradeLevel $level, string $reason): Student
    {
        $program = $student->program;
        if ($program && $program->department !== $level->department) {
            throw ValidationException::withMessages(['grade_level_id' => "{$level->name} is not in {$program->department->getLabel()} ({$program->code}). Change the course first."]);
        }
        if (! $program && $level->department->requiresProgram()) {
            throw ValidationException::withMessages(['grade_level_id' => "{$level->name} needs a course or strand. Set the course first."]);
        }

        return $this->apply($student, 'year_level', ['grade_level_id' => $level->id], $reason);
    }

    /**
     * Change the course (through its curriculum) the student follows from now on. With $enrollment,
     * that school year / semester's enrollment record is corrected too, so its assessment uses the new course
     * (its subject load and grades are not changed). A past semester with encoded grades can't be corrected;
     * the current semester can (see canCorrectEnrollment()).
     */
    public function changeCourse(Student $student, ?Curriculum $curriculum, string $reason, ?Enrollment $enrollment = null): Student
    {
        if ($enrollment) {
            if ($enrollment->student_id !== $student->id) {
                throw ValidationException::withMessages(['enrollment_id' => 'That enrollment belongs to another student.']);
            }
            if (! $curriculum) {
                throw ValidationException::withMessages(['enrollment_id' => 'Pick a curriculum to change an enrollment\'s course.']);
            }
            if (! self::canCorrectEnrollment($enrollment)) {
                throw ValidationException::withMessages(['enrollment_id' => 'Grades are already encoded for that past semester; its course can no longer be changed.']);
            }
            if ($enrollment->gradeLevel->department !== $curriculum->department) {
                throw ValidationException::withMessages(['enrollment_id' => "That enrollment is {$enrollment->gradeLevel->name}; the course must be in the same department."]);
            }
        }

        return DB::transaction(function () use ($student, $curriculum, $reason, $enrollment) {
            $new = ['program_id' => $curriculum?->program_id, 'curriculum_id' => $curriculum?->id];
            // A year level from another department no longer fits (e.g. SHS strand -> college course).
            $level = $student->gradeLevel;
            if ($level && $level->department !== ($curriculum?->department ?? $level->department)) {
                $new['grade_level_id'] = null;
            }
            if ($enrollment) {
                $new['enrollment'] = $enrollment->term->name;
                $enrollment->update(['program_id' => $curriculum->program_id, 'curriculum_id' => $curriculum->id]); // audited
            }

            return $this->apply($student, 'course', $new, $reason, skip: ['enrollment']);
        });
    }

    /** An enrollment whose course may still be corrected: no encoded grades yet, or the current semester's. */
    public static function canCorrectEnrollment(Enrollment $enrollment): bool
    {
        return $enrollment->term_id === Term::current()?->id || ! $enrollment->subjects()->whereHas('grades')->exists();
    }

    public function changeRegularity(Student $student, Regularity $regularity, string $reason): Student
    {
        return $this->apply($student, 'regularity', ['regularity' => $regularity], $reason);
    }

    /**
     * Save the new values, and log old -> new with the reason. Values in $skip are logged but not saved.
     *
     * @param  array<string, mixed>  $new
     * @param  array<int, string>  $skip
     */
    private function apply(Student $student, string $operation, array $new, string $reason, bool $forceFill = false, array $skip = []): Student
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Give the reason for this change (at least 5 characters).']);
        }

        $saved = array_diff_key($new, array_flip($skip));
        $old = collect($saved)->mapWithKeys(fn ($v, string $k) => [$k => $this->plain($student->getAttribute($k))])->all();
        $newPlain = collect($new)->map(fn ($v) => $this->plain($v))->all();

        if ($old == array_diff_key($newPlain, array_flip($skip)) && $skip === []) {
            throw ValidationException::withMessages(['reason' => 'Nothing changed.']);
        }

        return DB::transaction(function () use ($student, $operation, $saved, $old, $newPlain, $reason, $forceFill) {
            $forceFill ? $student->forceFill($saved)->save() : $student->update($saved);

            StudentRecordChange::query()->create([
                'student_id' => $student->id,
                'operation' => $operation,
                'old_values' => $old,
                'new_values' => $newPlain,
                'reason' => $reason,
                'changed_by' => auth()->id(),
            ]);

            return $student->refresh();
        });
    }

    private function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        };
    }
}
