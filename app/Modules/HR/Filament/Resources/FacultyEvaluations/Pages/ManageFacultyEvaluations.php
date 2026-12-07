<?php

namespace App\Modules\HR\Filament\Resources\FacultyEvaluations\Pages;

use App\Modules\HR\Filament\Resources\FacultyEvaluations\FacultyEvaluationResource;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\FacultyQuestionnaireResource;
use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Services\FacultyEvaluationService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class ManageFacultyEvaluations extends ManageRecords
{
    protected static string $resource = FacultyEvaluationResource::class;

    protected static ?string $title = 'Evaluation';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('studentSignIn')->label('Student sign-in')->url(route('student-evaluation.login'))->openUrlInNewTab(),
            Action::make('questionnaires')->label('Questionnaires')->color('gray')
                ->visible(fn (): bool => FacultyQuestionnaireResource::canAccess())
                ->url(FacultyQuestionnaireResource::getUrl()),
            CreateAction::make()->label('New evaluation')
                ->modalHeading('Create evaluation assignment')->modalWidth(Width::FourExtraLarge)
                ->modalSubmitActionLabel('Save evaluation')
                ->using(function (array $data, CreateAction $action): FacultyEvaluation {
                    try {
                        return app(FacultyEvaluationService::class)->create($data);
                    } catch (ValidationException $exception) {
                        $statePath = 'mountedActions.'.$action->getNestingIndex().'.data.';

                        throw ValidationException::withMessages(Arr::prependKeysWith($exception->errors(), $statePath));
                    }
                }),
        ];
    }
}
