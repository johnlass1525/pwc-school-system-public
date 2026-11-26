<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentService
{
    /**
     * Enroll a student for a term and load the subjects from the curriculum.
     *
     * @throws ValidationException when a business rule is broken (messages keyed by form field)
     */
    public function enroll(Student $student, Term $term, GradeLevel $level, ?Program $program = null, ?Section $section = null): Enrollment
    {
        $this->validate($student, $term, $level, $program, $section);

        return DB::transaction(function () use ($student, $term, $level, $program, $section) {
            if ($section) {
                // Lock the section so two enrollments can't both take the last seat.
                Section::query()->whereKey($section->id)->lockForUpdate()->first();
                if ($section->enrolledCount($term) >= $section->capacity) {
                    throw ValidationException::withMessages(['section_id' => "Section {$section->name} is full ({$section->capacity} students)."]);
                }
            }

            $enrollment = Enrollment::query()->create([
                'student_id' => $student->id,
                'term_id' => $term->id,
                'grade_level_id' => $level->id,
                'program_id' => $program?->id,
                'section_id' => $section?->id,
                'status' => EnrollmentStatus::Enrolled,
                'enrolled_at' => now(),
            ]);

            CurriculumSubject::query()
                ->for($level, $program, $term->type)
                ->get()
                ->each(fn (CurriculumSubject $row) => $enrollment->subjects()->firstOrCreate(['subject_id' => $row->subject_id]));

            return $enrollment;
        });
    }

    public function addSubject(Enrollment $enrollment, Subject $subject): void
    {
        if ($enrollment->subjects()->where('subject_id', $subject->id)->exists()) {
            throw ValidationException::withMessages(['subject_id' => "{$subject->code} is already in this enrollment."]);
        }

        $enrollment->subjects()->create(['subject_id' => $subject->id]);
    }

    /** Dropped subjects stay on record with a DRP remark; they are not deleted. */
    public function dropSubject(Enrollment $enrollment, Subject $subject): void
    {
        $enrollment->subjects()->where('subject_id', $subject->id)->firstOrFail()
            ->update(['remark' => SubjectRemark::Dropped]);
    }

    public function withdraw(Enrollment $enrollment, ?string $reason = null): Enrollment
    {
        $enrollment->update(['status' => EnrollmentStatus::Withdrawn, 'remarks' => $reason]);

        return $enrollment;
    }

    private function validate(Student $student, Term $term, GradeLevel $level, ?Program $program, ?Section $section): void
    {
        $errors = [];
        $department = $level->department;

        if ($student->status !== StudentStatus::Active) {
            $errors['student_id'] = "Only active students can be enrolled (student is {$student->status->getLabel()}).";
        }

        if (Enrollment::withTrashed()->where('student_id', $student->id)->where('term_id', $term->id)->exists()) {
            $errors['student_id'] = "Student is already enrolled for {$term->name}.";
        }

        if (! $department->acceptsTerm($term->type)) {
            $errors['term_id'] = $department->enrollsPerSemester()
                ? "{$department->getLabel()} enrolls per semester; choose a semester or summer term."
                : "{$department->getLabel()} enrolls for the full school year; choose the Full year term.";
        }

        if ($department->requiresProgram() && ! $program) {
            $errors['program_id'] = $department === Department::SeniorHigh
                ? 'Choose a strand.' : 'Choose a program.';
        }

        if ($program && $program->department !== $department) {
            $errors['program_id'] = "{$program->code} is not a {$department->getLabel()} program.";
        }

        if ($section && ($section->school_year_id !== $term->school_year_id || $section->grade_level_id !== $level->id)) {
            $errors['section_id'] = 'Section does not belong to this school year and grade level.';
        }

        if ($section && $section->program_id && $section->program_id !== $program?->id) {
            $errors['section_id'] = 'Section belongs to a different program.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
