<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\AccreditedSchool;
use App\Modules\Registrar\Models\AdmissionRequirement;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EntranceData;
use App\Modules\Registrar\Models\RegistrarMessage;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\Validator;

/**
 * Registrar > Entrance Data: a student's schools attended, admission date, documents presented and Form 17 data. The
 * documents presented are picked from the admission requirements set for the student's department, course and school
 * year of entry.
 */
class EntranceDataService
{
    /** @var list<string> */
    public const SCHOOL_FIELDS = ['elementary_school', 'secondary_school', 'college_school', 'primary_school', 'intermediate_school'];

    /** @return array{name: string, year: ?string, course: ?string, department: ?Department, program_id: ?int, school_year_id: ?int} */
    public function profile(Student $student): array
    {
        $student->loadMissing(['program', 'gradeLevel', 'curriculum.program', 'entryTerm']);
        $latest = $student->enrollments()->with(['term.schoolYear', 'gradeLevel', 'program'])->get()
            ->reject(fn (Enrollment $e) => $e->status === EnrollmentStatus::Withdrawn)
            ->sortByDesc(fn (Enrollment $e) => [$e->term->schoolYear->starts_on?->timestamp ?? 0, $e->term_id])
            ->first();
        $level = $latest?->gradeLevel ?? $student->gradeLevel;
        $program = $student->program ?? $latest?->program;
        $department = $student->curriculum?->department ?? $program?->department ?? $level?->department;
        $name = mb_strtoupper($student->last_name.', '.collect([$student->first_name, $student->middle_name, $student->suffix])->filter()->implode(' '));

        return [
            'name' => $name,
            'year' => $level?->name,
            'course' => $student->curriculum?->program_title ?: ($program?->name ? mb_strtoupper($program->name) : $department?->getLabel()),
            'department' => $department,
            'program_id' => $program?->id,
            'school_year_id' => $student->entryTerm?->school_year_id ?? $latest?->term?->school_year_id,
        ];
    }

    /** @return list<string> the admission requirements for the student's department, course and school year of entry */
    public function requirements(Student $student): array
    {
        $profile = $this->profile($student);

        return AdmissionRequirement::query()->for($profile['department'], $profile['program_id'], $profile['school_year_id'])
            ->pluck('name')->unique()->values()->all();
    }

    /** @return list<string> school names already on record, for suggestions */
    public function schoolNames(): array
    {
        $names = collect(self::SCHOOL_FIELDS)
            ->flatMap(fn (string $field) => EntranceData::query()->whereNotNull($field)->distinct()->pluck($field))
            ->merge(Student::query()->whereNotNull('last_school')->distinct()->pluck('last_school'))
            ->merge(AccreditedSchool::query()->where('is_active', true)->pluck('name'));

        return $names->map(fn ($name) => trim((string) $name))->filter(fn (string $name) => $name !== '' && strcasecmp($name, 'N/A') !== 0)
            ->unique(fn (string $name) => mb_strtolower($name))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** The saved entrance data, or a new one filled from the student record (school last attended, admission date). */
    public function forStudent(Student $student): EntranceData
    {
        return $student->entranceData()->first() ?? new EntranceData([
            'student_id' => $student->id,
            'admission_date' => $student->admitted_on,
        ]);
    }

    /**
     * Update only the admission date and documents presented (Admission Requirements > Student Admission), keeping the
     * rest of the entrance data.
     *
     * @param  list<string>  $documents
     */
    public function saveDocuments(Student $student, array $documents, ?string $admissionDate, ?User $by = null): EntranceData
    {
        Validator::make(['admission_date' => $admissionDate, 'documents' => $documents], [
            'admission_date' => 'nullable|date', 'documents' => 'array', 'documents.*' => 'string|max:255',
        ])->validate();

        $entrance = $this->forStudent($student);
        $entrance->fill([
            'student_id' => $student->id,
            'admission_date' => $admissionDate,
            'documents_presented' => array_values(array_unique($documents)),
            'updated_by' => $by?->id,
        ])->save();
        $this->postDocumentsMessage($entrance, $by);

        return $entrance;
    }

    /**
     * Keep the student's "Submitted: Report Card, Good Moral (12/2/2026)" message in the Message System (Advising,
     * Grade Releasing, Residency Status, On Logon) in step with the documents presented; removed when there are none.
     */
    public function postDocumentsMessage(EntranceData $entrance, ?User $by = null): void
    {
        $documents = array_values(array_filter($entrance->documents_presented ?? []));
        $message = RegistrarMessage::query()->where('student_id', $entrance->student_id)
            ->where('source', RegistrarMessage::SOURCE_ADMISSION_DOCUMENTS)->first();
        if ($documents === []) {
            $message?->delete();

            return;
        }

        $date = $entrance->admission_date ?? today();
        ($message ?? new RegistrarMessage([
            'student_id' => $entrance->student_id,
            'source' => RegistrarMessage::SOURCE_ADMISSION_DOCUMENTS,
            'targets' => RegistrarMessage::DOCUMENT_TARGETS,
            'is_active' => true,
            'posted_by' => $by?->id,
        ]))->fill([
            'body' => 'Submitted: '.implode(', ', $documents).' ('.$date->format('n/j/Y').')',
            'starts_on' => $date,
        ])->save();
    }

    /**
     * The student's admission requirements and which are still lacking.
     *
     * @return array{required: list<string>, submitted: list<string>, lacking: list<string>}
     */
    public function documentStatus(Student $student): array
    {
        $required = $this->requirements($student);
        $submitted = $student->entranceData?->documents_presented ?? [];

        return ['required' => $required, 'submitted' => $submitted, 'lacking' => array_values(array_diff($required, $submitted))];
    }

    /** @param array<string, mixed> $data */
    public function save(Student $student, array $data, ?User $by = null): EntranceData
    {
        $year = 'nullable|integer|min:1900|max:'.(now()->year + 1);
        $rules = [
            ...array_fill_keys(self::SCHOOL_FIELDS, 'nullable|string|max:255'),
            'admission_date' => 'nullable|date',
            'documents_presented' => 'nullable|array',
            'documents_presented.*' => 'string|max:255',
            'remarks' => 'nullable|string|max:2000',
        ];
        $names = ['elementary_school' => 'elementary', 'secondary_school' => 'secondary', 'college_school' => 'college',
            'primary_school' => 'primary school name', 'intermediate_school' => 'intermediate school name'];
        foreach (['primary', 'intermediate', 'secondary'] as $level) {
            $rules["{$level}_from"] = $year;
            $rules["{$level}_to"] = "{$year}|gte:{$level}_from";
            $names["{$level}_from"] = "{$level} year from";
            $names["{$level}_to"] = "{$level} year to";
        }
        $valid = Validator::make($data, $rules, [], $names)->validate();

        foreach (self::SCHOOL_FIELDS as $field) {
            $name = trim((string) ($valid[$field] ?? ''));
            $valid[$field] = $name === '' || strcasecmp($name, 'N/A') === 0 ? null : $name;
        }
        $valid['documents_presented'] = array_values(array_unique($valid['documents_presented'] ?? []));
        $valid['remarks'] = filled($valid['remarks'] ?? null) ? trim($valid['remarks']) : null;

        $entrance = $this->forStudent($student);
        $entrance->fill([...$valid, 'student_id' => $student->id, 'updated_by' => $by?->id])->save();
        $this->postDocumentsMessage($entrance, $by);

        return $entrance;
    }
}
