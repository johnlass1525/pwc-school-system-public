<?php

namespace App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages;

use App\Modules\HR\Filament\Resources\FacultyEvaluations\FacultyEvaluationResource;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\FacultyQuestionnaireResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFacultyQuestionnaires extends ListRecords
{
    protected static string $resource = FacultyQuestionnaireResource::class;

    protected static ?string $title = 'Questionnaire Management';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('evaluations')->label('Evaluations')->color('gray')->url(FacultyEvaluationResource::getUrl()),
            CreateAction::make()->label('Create questionnaire'),
        ];
    }
}
