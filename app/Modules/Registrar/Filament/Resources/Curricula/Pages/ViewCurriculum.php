<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\Pages;

use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Services\CurriculumService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * The curriculum as a printed prospectus (year → semester → subjects, hours, units, prerequisites).
 *
 * @property Curriculum $record
 */
class ViewCurriculum extends ViewRecord
{
    protected static string $resource = CurriculumResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print prospectus')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('documents.prospectus', $this->record), shouldOpenInNewTab: true),
            Action::make('duplicate')
                ->label('Duplicate as new curriculum year')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->authorize('create')
                ->modalDescription('Copies every subject and prerequisite into a new curriculum year, so you only change what the new CHED/DepEd issuance revised. Students on this curriculum stay on it.')
                ->fillForm(fn () => [
                    'year_from' => now()->year,
                    'year_to' => now()->year + 1,
                    'close_old' => true,
                ])
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('year_from')->label('Curriculum year')->numeric()->required()->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, Set $set) => $state ? $set('year_to', (int) $state + 1) : null),
                        TextInput::make('year_to')->label('to')->numeric()->required()->gt('year_from'),
                    ]),
                    TextInput::make('reference')->label('CHED / DepEd reference')->maxLength(255),
                    TextInput::make('code')->maxLength(30)->placeholder('Automatic'),
                    TextInput::make('name')->maxLength(255)->placeholder('Automatic'),
                    Toggle::make('close_old')->label("Close {$this->record->curriculum_year} to new students"),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $data = CurriculumResource::prepareForSave([
                            ...$data,
                            'program_id' => $this->record->program_id,
                            'department' => $this->record->department,
                            'major' => $this->record->major,
                            'class_schedule' => $this->record->class_schedule->value,
                        ]);
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not duplicated')->body(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    $copy = app(CurriculumService::class)->duplicate($this->record, $data, (bool) $data['close_old']);
                    Notification::make()->success()->title("{$copy->name} created with {$copy->subjects()->count()} subjects")->send();
                    $this->redirect(CurriculumResource::getUrl('edit', ['record' => $copy]));
                }),
            EditAction::make()->label('Build curriculum')->icon(Heroicon::OutlinedWrenchScrewdriver),
        ];
    }
}
