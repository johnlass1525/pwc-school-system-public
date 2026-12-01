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
