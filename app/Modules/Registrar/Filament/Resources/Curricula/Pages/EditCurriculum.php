<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\Pages;

use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCurriculum extends EditRecord
{
    protected static string $resource = CurriculumResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()->label('Prospectus'),
            DeleteAction::make()
                ->hidden(fn (Curriculum $record) => $record->students()->exists() || $record->trashed())
                ->modalDescription('Only curricula without students can be deleted. To retire one, turn off "Open to new students".'),
            RestoreAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
