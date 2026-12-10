<?php

namespace App\Modules\Faculty\Services;

use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\GradingSetupService;
use App\Modules\Registrar\Services\SignatoryService;
use App\Support\SchoolTheme;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

class FacultyGradeSheet
{
    public function __construct(
        private FacultyClassroom $classroom,
        private GradingSetupService $gradingSetup,
        private GradingService $grading,
        private SignatoryService $signatories,
        private SchoolTheme $theme,
    ) {}

    public function pdf(ClassSchedule $class): DomPdf
    {
        $pdf = Pdf::loadView('faculty::final-grade-sheet', $this->build($class))->setPaper(config('school.paper', 'letter'), 'landscape');
        $pdf->render();

        $document = $pdf->getDomPDF();
        $canvas = $document->getCanvas();
        $font = $document->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(28, $canvas->get_height() - 16,
            "{$class->subject->code} / {$class->section->name} / {$class->term->schoolYear->name}  |  Page {PAGE_NUM} of {PAGE_COUNT}",
            $font, 7, [0.30, 0.30, 0.30]);

        return $pdf;
    }

    /** @return array<string, mixed> */
    public function build(ClassSchedule $class): array
    {
        $class->loadMissing(['subject', 'section.gradeLevel', 'term.schoolYear', 'instructor']);
        $department = $class->section->gradeLevel->department;
        $rules = $this->gradingSetup->rules($department, $class->term->school_year_id);

        return [
            'class' => $class,
            'schoolName' => $this->theme->name(),
            'periods' => $rules['periods'],
            'roster' => $this->classroom->roster($class)->with('grades')->get(),
            'equivalents' => $this->grading->gradeEquivalents($department, $class->term->school_year_id),
            'signatories' => $this->signatories->for($department),
        ];
    }
}
