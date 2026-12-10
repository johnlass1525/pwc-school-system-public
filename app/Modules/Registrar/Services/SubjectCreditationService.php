<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\SubjectCreditation;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;

/**
 * Subject Units Creditation: credit a subject of the student's curriculum from studies elsewhere (transferees,
 * shiftees, second coursers). The checklist (and so residency evaluation, prerequisites and the graduation check)
 * counts a credited subject as passed with the units credited. Removing a credit soft-deletes it (audited).
 */
class SubjectCreditationService
{
    public function __construct(private OldStudentRecordService $oldRecords, private PrerequisiteService $prerequisites) {}

    /**
     * @param  array{subject_id: int, taken_at?: ?string, taken_code?: ?string, taken_title?: ?string, grade?: float|string|null, units_credited?: float|string|null, credited_on?: ?string, remarks?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function credit(Student $student, array $data, ?User $by = null): SubjectCreditation
    {
        $row = CurriculumSubject::query()->with(['subject', 'gradeLevel'])
            ->where('curriculum_id', $student->curriculum_id ?? 0)->where('subject_id', $data['subject_id'] ?? 0)->first();
        if (! $row) {
            throw ValidationException::withMessages(['subject_id' => 'Pick a subject of the student\'s curriculum.']);
        }
        $subject = $row->subject;

        $existing = SubjectCreditation::query()->where('student_id', $student->id)->where('subject_id', $subject->id)->first();
        if (! $existing && $this->prerequisites->passedSubjectIds($student)->contains($subject->id)) {
            throw ValidationException::withMessages(['subject_id' => "{$student->full_name} already passed {$subject->code}."]);
        }

        $grade = $data['grade'] ?? null;
        if (filled($grade)) {
            try {
                $this->oldRecords->assertGrade($row->gradeLevel, ['subject_id' => $subject->id, 'grade' => $grade], 0);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['grade' => collect($e->errors())->flatten()->first()]);
            }
            if (! app(GradingService::class)->passes($row->gradeLevel->department, round((float) $grade, 2))) {
                throw ValidationException::withMessages(['grade' => 'Only a passing grade can be credited.']);
            }
        }

        $units = filled($data['units_credited'] ?? null) ? round((float) $data['units_credited'], 1) : (float) $subject->units;
        if ($units < 0 || $units > (float) $subject->units) {
            throw ValidationException::withMessages(['units_credited' => "Units credited are from 0 to {$subject->units}."]);
        }

        $clean = fn ($value) => filled($value) ? trim((string) $value) : null;
        $credit = $existing ?? new SubjectCreditation(['student_id' => $student->id, 'subject_id' => $subject->id]);
        $credit->fill([
            'taken_at' => $clean($data['taken_at'] ?? null),
            'taken_code' => filled($data['taken_code'] ?? null) ? strtoupper(trim($data['taken_code'])) : null,
            'taken_title' => $clean($data['taken_title'] ?? null),
            'grade' => filled($grade) ? round((float) $grade, 2) : null,
            'units_credited' => $units,
            'credited_on' => $data['credited_on'] ?? now()->toDateString(),
            'remarks' => $clean($data['remarks'] ?? null),
            'recorded_by' => $by?->id,
        ])->save();

        return $credit;
    }

    public function remove(SubjectCreditation $credit): void
    {
        $credit->delete();
    }
}
