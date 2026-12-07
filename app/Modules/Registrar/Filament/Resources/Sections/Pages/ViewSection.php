<?php

namespace App\Modules\Registrar\Filament\Resources\Sections\Pages;

use App\Modules\Registrar\Exports\ClassListExport;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/** @property Section $record */
class ViewSection extends ViewRecord
{
    protected static string $resource = SectionResource::class;

    public function getTitle(): string
    {
        return $this->record->label;
    }

    /** Terms of this section's school year that have enrollments in the section. */
    private function termOptions(): array
    {
        return Term::query()
            ->where('school_year_id', $this->record->school_year_id)
            ->whereHas('enrollments', fn ($q) => $q->where('section_id', $this->record->id))
            ->get()
            ->sortBy(fn (Term $t) => array_search($t->type, \App\Modules\Registrar\Enums\TermType::cases(), true))
            ->mapWithKeys(fn (Term $t) => [$t->id => $t->type->getLabel()])
            ->all();
    }

    private function termField(): Select
    {
        return Select::make('term_id')
            ->label(fn () => 'Semester ('.$this->record->schoolYear?->name.')')
            ->options(fn () => $this->termOptions())
            ->default(fn () => array_key_first($this->termOptions()))
            ->required();
    }

    /** Nursery to Grade 12 sections get the DepEd school forms. */
    private function isBasicEducation(): bool
    {
        return ! $this->record->gradeLevel->department->usesPointScale();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printReportCards')
                ->label('Print report cards')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn () => auth()->user()->can('registrar.grades') || auth()->user()->can('registrar.documents'))
                ->modalDescription('One report card per page for every enrolled student in this section.')
                ->modalSubmitActionLabel('Open PDF')
                ->schema([$this->termField()])
                ->action(fn (array $data) => $this->js('window.open('.json_encode(
                    route('documents.section-report-cards', ['section' => $this->record, 'term' => $data['term_id']])
                ).', "_blank")')),

            // DepEd school forms of the section (Nursery to Grade 12).
            Action::make('printSf9')
                ->label('Print SF9')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->visible(fn () => $this->isBasicEducation() && (auth()->user()->can('registrar.grades') || auth()->user()->can('registrar.documents')))
                ->modalHeading("SF9 Learner's Progress Report Card")
                ->modalDescription('The DepEd report card of every enrolled learner in this section: two landscape pages each (outside and inside), on legal paper. Attendance and observed values are left for the adviser to fill in.')
                ->modalSubmitActionLabel('Open PDF')
                ->schema([$this->termField()])
                ->action(fn (array $data) => $this->js('window.open('.json_encode(
                    route('documents.section-sf9', ['section' => $this->record, 'term' => $data['term_id']])
                ).', "_blank")')),

            Action::make('printSf1')
                ->label('SF1 School Register')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->visible(fn () => $this->isBasicEducation() && (auth()->user()->can('registrar.grades') || auth()->user()->can('registrar.documents')))
                ->modalDescription("DepEd School Form 1 of the section, boys first, on legal paper (landscape). Mother tongue, IP, religion and address parts come from each learner's DepEd learner information.")
                ->modalSubmitActionLabel('Open PDF')
                ->schema([$this->termField()])
                ->action(fn (array $data) => $this->js('window.open('.json_encode(
                    route('documents.sf1', ['section' => $this->record, 'term' => $data['term_id']])
                ).', "_blank")')),

            Action::make('exportClassList')
                ->label('Export class list')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->schema([$this->termField()])
                ->modalSubmitActionLabel('Download Excel')
                ->action(function (array $data) {
                    $term = Term::query()->findOrFail($data['term_id']);

                    return Excel::download(
                        new ClassListExport($this->record, $term),
                        Str::slug("class-list-{$this->record->label}-{$term->name}").'.xlsx',
                    );
                }),

            EditAction::make(),
        ];
    }
}
