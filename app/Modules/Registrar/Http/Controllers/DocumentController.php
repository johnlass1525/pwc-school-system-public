<?php

namespace App\Modules\Registrar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ResidencyStatus;
use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\DocumentService;
use App\Modules\Students\Models\Student;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Streams registrar PDFs inline so they open in a browser tab for printing. */
class DocumentController extends Controller
{
    public function __construct(private DocumentService $documents) {}

    public function reportCard(Enrollment $enrollment): Response
    {
        abort_unless($this->canPrintReportCards(), 403);

        return $this->documents->reportCardPdf($enrollment)
            ->stream(Str::slug("report-card-{$enrollment->student->student_no}-{$enrollment->term->name}").'.pdf');
    }

    public function sectionReportCards(Section $section, Term $term): Response
    {
        abort_unless($this->canPrintReportCards(), 403);

        return $this->documents->sectionReportCardsPdf($section, $term)
            ->stream(Str::slug("report-cards-{$section->label}-{$term->name}").'.pdf');
    }

    public function prospectus(Curriculum $curriculum): Response
    {
        abort_unless(auth()->user()->can('registrar.view'), 403);

        return $this->documents->prospectusPdf($curriculum)->stream(Str::slug("prospectus-{$curriculum->code}").'.pdf');
    }

    /**
     * Subject Maintenance's Print list: the subjects shown with the list's department, code letters and search
     * (?department=&from=&to=&search=).
     */
    public function subjectList(): Response
    {
        abort_unless(SubjectResource::canViewAny(), 403);

        return $this->documents->subjectListPdf(
            request()->string('department')->toString() ?: null,
            request()->string('from')->toString() ?: null,
            request()->string('to')->toString() ?: null,
            request()->string('search')->toString() ?: null,
        )->stream('subject-list.pdf');
    }

    /** Subjects a faculty member can teach, and (with ?term=) the classes they handle that semester. */
    public function facultyLoad(Employee $employee): Response
    {
        abort_unless(FacultySubjects::canAccess(), 403);
        $term = request()->integer('term') ? Term::query()->findOrFail(request()->integer('term')) : null;

        return $this->documents->facultyLoadPdf($employee, $term)
            ->stream(Str::slug("faculty-load-{$employee->employee_no}".($term ? "-{$term->name}" : '')).'.pdf');
    }

    /** Curriculum checklist for advising; not logged (it isn't an official record). */
    public function checklist(Student $student): Response
    {
        abort_unless(auth()->user()->can('registrar.view'), 403);
        abort_unless($student->curriculum_id !== null, 404);

        return $this->documents->checklistPdf($student)->stream(Str::slug("checklist-{$student->student_no}").'.pdf');
    }

    /** Residency Status of a student (Registrar > Residency Status); not logged (it isn't an official record). */
    public function residencyStatus(Student $student): Response
    {
        abort_unless(ResidencyStatus::canAccess(), 403);

        return $this->documents->residencyStatusPdf($student, request()->boolean('hide_units'), request()->boolean('hide_gwa'))
            ->stream(Str::slug("residency-status-{$student->student_no}").'.pdf');
    }

    public function issuance(DocumentIssuance $issuance): Response
    {
        abort_unless(auth()->user()->can('view', $issuance), 403);

        return $this->documents->issuancePdf($issuance)->stream("{$issuance->control_no}.pdf");
    }

    private function canPrintReportCards(): bool
    {
        $user = auth()->user();

        return $user->can('registrar.grades') || $user->can('registrar.documents');
    }
}
