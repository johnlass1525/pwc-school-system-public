<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use App\Support\SchoolTheme;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues and renders registrar documents. Transcripts and certificates are logged
 * with a control number (e.g. TOR-2026-000001) so each release can be traced and reprinted.
 */
class DocumentService
{
    public function __construct(
        private ReportCardService $reportCards,
        private TranscriptService $transcripts,
    ) {}

    /** @throws ValidationException */
    public function issue(DocumentType $type, Student $student, ?Enrollment $enrollment, ?string $purpose, ?User $by): DocumentIssuance
    {
        if ($type->requiresEnrollment()) {
            if (! $enrollment || $enrollment->student_id !== $student->id) {
                throw ValidationException::withMessages(['enrollment_id' => 'Choose the enrollment to certify.']);
            }
            if ($type === DocumentType::EnrollmentCertificate && $enrollment->status !== EnrollmentStatus::Enrolled) {
                throw ValidationException::withMessages(['enrollment_id' => "Enrollment is {$enrollment->status->getLabel()}; only current enrollments can be certified."]);
            }
        }

        if ($type === DocumentType::Transcript && $student->enrollments()->doesntExist()) {
            throw ValidationException::withMessages(['student_id' => 'Student has no enrollment records yet.']);
        }

        return DB::transaction(function () use ($type, $student, $enrollment, $purpose, $by) {
            $issuance = DocumentIssuance::query()->create([
                'type' => $type,
                'student_id' => $student->id,
                'enrollment_id' => $enrollment?->id,
                'purpose' => $purpose,
                'issued_by' => $by?->id,
                'issued_at' => now(),
            ]);
            $issuance->control_no = sprintf('%s-%s-%06d', $type->prefix(), $issuance->issued_at->format('Y'), $issuance->id);
            $issuance->save();

            return $issuance;
        });
    }

    /** View data for an issued document. @return array<string, mixed> */
    public function issuanceData(DocumentIssuance $issuance): array
    {
        $issuance->loadMissing(['student', 'enrollment.term.schoolYear', 'enrollment.gradeLevel', 'enrollment.program', 'issuer']);

        $data = match ($issuance->type) {
            DocumentType::Transcript => $this->transcripts->build($issuance->student),
            default => ['student' => $issuance->student, 'enrollment' => $issuance->enrollment],
        };

        return [...$data, 'issuance' => $issuance];
    }

    public function issuancePdf(DocumentIssuance $issuance): DomPdf
    {
        return $this->pdf($issuance->type->view(), $this->issuanceData($issuance));
    }

    public function reportCardPdf(Enrollment $enrollment): DomPdf
    {
        return $this->pdf('registrar::pdf.report-cards', ['cards' => [$this->reportCards->build($enrollment)]]);
    }

    public function prospectusPdf(Curriculum $curriculum): DomPdf
    {
        return $this->pdf('registrar::pdf.prospectus', app(ProspectusService::class)->build($curriculum));
    }

    public function facultyLoadPdf(Employee $employee, ?Term $term): DomPdf
    {
        return $this->pdf('registrar::pdf.faculty-load', app(FacultyLoadService::class)->report($employee, $term));
    }

    /** Subject Maintenance's printed list, filtered like the page (department, code letters, code or name). */
    public function subjectListPdf(?string $department, ?string $from, ?string $to, ?string $search): DomPdf
    {
        $department = $department ? Department::tryFrom($department) : null;
        $search = trim((string) $search);
        $subjects = SubjectResource::codeStartsBetween(
            Subject::query()->with('encoder'), $from, $to)
            ->when($department, fn ($q) => $q->where('department', $department))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
            ->orderBy('code')->get();

        return $this->pdf('registrar::pdf.subject-list', [
            'subjects' => $subjects,
            'filters' => array_values(array_filter([
                $department?->getLabel(),
                $from || $to ? 'Code starts with '.($from ?: $to).($to && $to !== $from ? " to {$to}" : '') : null,
                $search !== '' ? "Code or name: {$search}" : null,
            ])),
        ])->setPaper(config('school.paper', 'letter'), 'landscape');
    }

    public function checklistPdf(Student $student): DomPdf
    {
        return $this->pdf('registrar::pdf.checklist', app(ChecklistService::class)->build($student));
    }

    /** Residency Status (every subject taken in this school); units and GWA can be left out. */
    public function residencyStatusPdf(Student $student, bool $hideUnits, bool $hideGwa): DomPdf
    {
        return $this->pdf('registrar::pdf.residency-status', [
            ...app(ResidencyStatusService::class)->build($student),
            'sign' => app(SignatoryService::class)->forStudent($student),
            'printedBy' => auth()->user()?->name,
            'hideUnits' => $hideUnits,
            'hideGwa' => $hideGwa,
        ]);
    }

    /** All report cards of a section for one term, one card per page. */
    public function sectionReportCardsPdf(Section $section, Term $term): DomPdf
    {
        $enrollments = $section->enrollments()
            ->where('enrollments.term_id', $term->id)
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderByDesc('students.sex')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->select('enrollments.*')
            ->get();

        return $this->pdf('registrar::pdf.report-cards', [
            'cards' => $enrollments->map(fn (Enrollment $e) => $this->reportCards->build($e))->all(),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data): DomPdf
    {
        return Pdf::loadView($view, [...$data, 'school' => $this->school()])
            ->setOption('isFontSubsettingEnabled', true) // embed only the glyphs used (~50 KB instead of ~850 KB)
            ->setPaper(config('school.paper', 'letter'));
    }

    /** @return array<string, mixed> */
    public function school(): array
    {
        $school = config('school');
        $theme = app(SchoolTheme::class);
        $school['logo'] = $theme->logoPath();
        $school['system_name'] = $theme->name();

        return $school;
    }
}
