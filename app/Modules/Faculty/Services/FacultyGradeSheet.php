<?php

namespace App\Modules\Faculty\Services;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\GradingSetup;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\GradingSetupService;
use App\Modules\Registrar\Services\SignatoryService;
use App\Support\SchoolTheme;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Collection;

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
            'equivalents' => $this->gradeEquivalents($department, $rules),
            'signatories' => $this->signatories->for($department),
        ];
    }

    /**
     * @param  array{entry: string, passing: float, lowest: float, conversion: list<array{min: float, grade: float}>}  $rules
     * @return list<array{string, string}>
     */
    private function gradeEquivalents(Department $department, array $rules): array
    {
        if (! $department->usesPointScale()) {
            $passing = GradingService::number($rules['passing']).'%';

            return [["{$passing} and above", 'Passed'], ["Below {$passing}", 'Failed'], ['INC', 'Incomplete']];
        }

        if ($rules['entry'] === GradingSetup::ENTRY_POINTS) {
            $scale = config('grading.points_scale');

            return [
                [number_format(min($scale), 2).'-'.number_format($rules['passing'], 2), 'Passed'],
                [number_format(max($scale), 2), 'Failed'],
                ['INC', 'Incomplete'],
            ];
        }

        return collect(range(100, (int) round($rules['lowest'])))
            ->groupBy(fn (int $percent): string => number_format($this->grading->convert($percent, $rules['conversion']), 2))
            ->map(fn (Collection $percentages, string $grade): array => [$grade, $percentages->count() === 1
                ? "{$percentages->first()}%"
                : "{$percentages->last()}-{$percentages->first()}%"])
            ->values()->push(['INC', 'Incomplete'])->all();
    }
}
