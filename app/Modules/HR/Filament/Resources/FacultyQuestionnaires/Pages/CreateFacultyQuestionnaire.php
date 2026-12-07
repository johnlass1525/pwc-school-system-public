<?php

namespace App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages;

use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\FacultyQuestionnaireResource;
use App\Modules\HR\Models\FacultyQuestionnaire;
use App\Modules\HR\Services\FacultyQuestionnaireService;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateFacultyQuestionnaire extends CreateRecord
{
    protected static string $resource = FacultyQuestionnaireResource::class;

    protected static bool $canCreateAnother = false;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Save questionnaire');
    }

    protected function handleRecordCreation(array $data): FacultyQuestionnaire
    {
        return app(FacultyQuestionnaireService::class)->saveDraft($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl();
    }
}
