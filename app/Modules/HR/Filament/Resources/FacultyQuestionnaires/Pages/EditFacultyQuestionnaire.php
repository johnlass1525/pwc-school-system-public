<?php

namespace App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages;

use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\FacultyQuestionnaireResource;
use App\Modules\HR\Models\FacultyQuestionnaire;
use App\Modules\HR\Services\FacultyQuestionnaireService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditFacultyQuestionnaire extends EditRecord
{
    protected static string $resource = FacultyQuestionnaireResource::class;

    /** @param FacultyQuestionnaire $record */
    protected function handleRecordUpdate(Model $record, array $data): FacultyQuestionnaire
    {
        return app(FacultyQuestionnaireService::class)->saveDraft($data, $record);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl();
    }
}
