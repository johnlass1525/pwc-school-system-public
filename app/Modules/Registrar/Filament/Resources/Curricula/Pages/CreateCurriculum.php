<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\Pages;

use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Services\CurriculumService;
use Filament\Resources\Pages\CreateRecord;

class CreateCurriculum extends CreateRecord
{
    protected static string $resource = CurriculumResource::class;

    protected static ?string $title = 'New curriculum';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return CurriculumResource::prepareForSave($data);
    }

    /** Pre-Nursery to Grade 10: start from the grade-level subject lists when asked. */
    protected function afterCreate(): void
    {
        if ($this->data['copy_grade_level_subjects'] ?? false) {
            app(CurriculumService::class)->copyGradeLevelSubjects($this->record);
        }
    }

    /** Go straight to the builder to add subjects. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
