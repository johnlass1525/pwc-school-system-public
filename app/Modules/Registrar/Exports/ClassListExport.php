<?php

namespace App\Modules\Registrar\Exports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Class list for one section and term: enrolled students, boys first, then alphabetical. */
class ClassListExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithTitle
{
    private int $row = 0;

    public function __construct(private Section $section, private Term $term) {}

    public function collection(): Collection
    {
        return $this->section->enrollments()
            ->where('enrollments.term_id', $this->term->id)
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderByDesc('students.sex')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->select('enrollments.*')
            ->with(['student.guardians'])
            ->get();
    }

    public function headings(): array
    {
        return ['#', 'Student no.', 'LRN', 'Last name', 'First name', 'Middle name', 'Suffix', 'Sex',
            'Birthdate', 'Age', 'Address', 'Contact no.', 'Parent / guardian', 'Guardian contact no.'];
    }

    /** @param  Enrollment  $enrollment */
    public function map($enrollment): array
    {
        $s = $enrollment->student;
        $guardian = $s->guardians->firstWhere('pivot.is_primary', true) ?? $s->guardians->first();

        return [
            ++$this->row,
            $s->student_no,
            $s->lrn,
            $s->last_name,
            $s->first_name,
            $s->middle_name,
            $s->suffix,
            $s->sex->getLabel(),
            $s->birthdate?->format('Y-m-d'),
            $s->birthdate?->age,
            $s->address,
            $s->contact_no,
            $guardian ? "{$guardian->full_name} ({$guardian->pivot->relationship->getLabel()})" : null,
            $guardian?->contact_no,
        ];
    }

    public function title(): string
    {
        return mb_substr("{$this->section->gradeLevel->name} {$this->section->name}", 0, 31);
    }
}
