<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\DepartmentSignatory;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Models\Student;

/**
 * Signatories for printed documents. Each department has its head (Principal for Basic Education, Dean for College)
 * and may have its own registrar; blank names fall back to SCHOOL_PRINCIPAL and SCHOOL_REGISTRAR in .env.
 */
class SignatoryService
{
    /** @return array{head_title: string, head_name: string, registrar_name: string} */
    public function for(?Department $department): array
    {
        $row = $department ? DepartmentSignatory::query()->where('department', $department)->first() : null;

        return [
            'head_title' => $row?->head_title ?: ($department === Department::College ? 'Dean' : 'Principal'),
            'head_name' => $row?->head_name ?: (string) config('school.principal_name'),
            'registrar_name' => $row?->registrar_name ?: (string) config('school.registrar_name'),
        ];
    }

    /** @return array{head_title: string, head_name: string, registrar_name: string} for an enrollment's department */
    public function forEnrollment(?Enrollment $enrollment): array
    {
        return $this->for($enrollment?->gradeLevel?->department);
    }

    /** @return array{head_title: string, head_name: string, registrar_name: string} for the student's latest department */
    public function forStudent(Student $student): array
    {
        $latest = $student->enrollments()->with(['term.schoolYear', 'gradeLevel'])->get()
            ->sortByDesc(fn (Enrollment $e) => [$e->term?->schoolYear?->starts_on?->timestamp ?? 0, $e->term_id])->first();

        return $this->for($latest?->gradeLevel?->department ?? $student->program?->department);
    }

    /**
     * Save the signatories of every department.
     *
     * @param  array<string, array{head_title?: string|null, head_name?: string|null, registrar_name?: string|null}>  $rows  department value => names
     */
    public function save(array $rows): void
    {
        foreach (Department::cases() as $department) {
            $data = $rows[$department->value] ?? null;
            if ($data === null) {
                continue;
            }

            DepartmentSignatory::query()->updateOrCreate(['department' => $department], [
                'head_title' => trim((string) ($data['head_title'] ?? '')) ?: ($department === Department::College ? 'Dean' : 'Principal'),
                'head_name' => trim((string) ($data['head_name'] ?? '')) ?: null,
                'registrar_name' => trim((string) ($data['registrar_name'] ?? '')) ?: null,
            ]); // audited
        }
    }
}
