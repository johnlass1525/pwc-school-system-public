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
use Filament\Support\Icons\Heroicon;

/** @property Curriculum $record */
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
            Action::make('duplicate')
                ->label('Duplicate as new curriculum')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->authorize('create')
                ->modalDescription('Copies every subject into a new curriculum, so you only change what the new CHED/DepEd issuance revised. Students on this curriculum stay on it.')
                ->fillForm(fn () => [
                    'code' => '',
                    'name' => '',
                    'reference' => '',
                    'close_old' => true,
                ])
                ->schema([
                    TextInput::make('code')->required()->maxLength(30)->unique('curricula', 'code')->placeholder('BSED-2025'),
                    TextInput::make('name')->required()->maxLength(255)->placeholder('BSEd Curriculum 2025'),
                    TextInput::make('effective_school_year')->label('Effective school year')->placeholder('2025-2026')->regex('/^\d{4}-\d{4}$/'),
                    TextInput::make('reference')->label('CHED / DepEd reference')->maxLength(255),
                    Toggle::make('close_old')->label("Close {$this->record->code} to new students"),
                ])
                ->action(function (array $data) {
                    $copy = app(CurriculumService::class)->duplicate($this->record, $data, (bool) $data['close_old']);
                    Notification::make()->success()->title("{$copy->code} created with {$copy->subjects()->count()} subjects")->send();
                    $this->redirect(CurriculumResource::getUrl('view', ['record' => $copy]));
                }),
            EditAction::make(),
        ];
    }
}
