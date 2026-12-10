<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\AccreditedSchool;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cross-Enrolee Grade Encoding (old system's CROSS-ENROLEE STUDENT DATA MANAGEMENT): a subject the student took at
 * another school, credited to a subject of their curriculum. It is kept on the old-record enrollment of that school year
 * and semester (created when missing, like Old Student Data Mgmt) with the school's name, the code and title used there,
 * the units credited, the final grade and remark, so the checklist, residency evaluation and graduation check count it.
 */
class CrossEnroleeGradeService
{
    /** @var array<string, string> remark chosen => label; none = from the final grade */
    public const REMARKS = ['passed' => 'Passed', 'failed' => 'Failed', 'incomplete' => 'INC', 'dropped' => 'Dropped'];

    public function __construct(private OldStudentRecordService $oldRecords) {}

    /** @return list<string> schools already on record for cross-enrolled subjects, and the accredited schools */
    public function schools(): array
    {
        return EnrollmentSubject::query()->whereNotNull('taken_at')->distinct()->pluck('taken_at')
            ->merge(AccreditedSchool::query()->where('is_active', true)->pluck('name'))
            ->unique(fn (string $name) => mb_strtolower($name))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * @param  array{school: string, year_from: int|string, year_to: int|string, semester: string|TermType, grade_level_id: int, subject_id: int, taken_code?: ?string, taken_title?: ?string, credit_earned?: float|string|null, final_grade?: float|string|null, remark?: ?string, is_internship?: bool}  $data
     *
     * @throws ValidationException
     */
    public function save(Student $student, array $data): EnrollmentSubject
    {
        $school = trim((string) ($data['school'] ?? ''));
        if ($school === '') {
            throw ValidationException::withMessages(['school' => 'Give the school where the subject was taken.']);
        }
        if ((int) $data['year_to'] !== (int) $data['year_from'] + 1) {
            throw ValidationException::withMessages(['year_to' => 'The school year ends the year after it starts (2025 to 2026).']);
        }
        $level = GradeLevel::query()->findOrFail($data['grade_level_id']);
        $subject = Subject::query()->withTrashed()->findOrFail($data['subject_id']);
        $type = $data['semester'] instanceof TermType ? $data['semester'] : TermType::from($data['semester']);
        $grade = $data['final_grade'] ?? null;
        $remark = $data['remark'] ?? null;
        if (blank($grade) && blank($remark)) {
            throw ValidationException::withMessages(['final_grade' => 'Enter the final grade or choose a remark.']);
        }
        if (filled($remark) && ! array_key_exists($remark, self::REMARKS)) {
            throw ValidationException::withMessages(['remark' => 'Choose a remark from the list.']);
        }
        if (filled($grade)) {
            try {
                $this->oldRecords->assertGrade($level, ['subject_id' => $subject->id, 'grade' => $grade], 0);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['final_grade' => collect($e->errors())->flatten()->first()]);
            }
        }
        $credit = $data['credit_earned'] ?? null;
        if (filled($credit) && (! is_numeric($credit) || (float) $credit < 0 || (float) $credit > 30)) {
            throw ValidationException::withMessages(['credit_earned' => 'Credit earned is from 0 to 30 units.']);
        }

        return DB::transaction(function () use ($student, $data, $school, $level, $subject, $type, $grade, $remark, $credit) {
            $term = $this->oldRecords->term("{$data['year_from']}-{$data['year_to']}", $type);
            $enrollment = Enrollment::query()->where('student_id', $student->id)->where('term_id', $term->id)->first();
            if ($enrollment && ! $enrollment->is_old_record) {
                throw ValidationException::withMessages(['year_from' => "{$student->full_name} is enrolled in {$term->name} in this system; only terms before this system can be encoded here."]);
            }
            $enrollment ??= Enrollment::query()->create([
                'student_id' => $student->id,
                'term_id' => $term->id,
                'grade_level_id' => $level->id,
                'program_id' => $student->program_id,
                'curriculum_id' => $student->curriculum_id,
                'status' => EnrollmentStatus::Completed,
                'is_old_record' => true,
                'remarks' => 'Old student record',
            ]);

            $grade = filled($grade) ? round((float) $grade, 2) : null;
            $line = EnrollmentSubject::query()->firstOrNew(['enrollment_id' => $enrollment->id, 'subject_id' => $subject->id]);
            $line->fill([
                'final_grade' => $grade,
                'final_percentage' => null,
                'remark' => match ($remark) {
                    'passed' => SubjectRemark::Passed,
                    'failed' => SubjectRemark::Failed,
                    'incomplete' => SubjectRemark::Incomplete,
                    'dropped' => SubjectRemark::Dropped,
                    default => app(GradingService::class)->passes($level->department, $grade) ? SubjectRemark::Passed : SubjectRemark::Failed,
                },
                'taken_at' => $school,
                'taken_code' => filled($data['taken_code'] ?? null) ? strtoupper(trim($data['taken_code'])) : null,
                'taken_title' => filled($data['taken_title'] ?? null) ? trim($data['taken_title']) : null,
                'credit_earned' => filled($credit) ? round((float) $credit, 1) : null,
                'is_internship' => (bool) ($data['is_internship'] ?? false),
            ])->save();

            return $line;
        });
    }
}
