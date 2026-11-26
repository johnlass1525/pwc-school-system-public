<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\Pages;

use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCurriculum extends CreateRecord
{
    protected static string $resource = CurriculumResource::class;

    protected static ?string $title = 'New curriculum';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return CurriculumResource::prepareForSave($data);
    }

    /** Go straight to the builder to add subjects. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
