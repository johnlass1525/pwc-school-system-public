<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\FacultyQuestionnaire;
use Illuminate\Support\Facades\DB;

class FacultyQuestionnaireService
{
    /** @param array{title: string, instructions: ?string, groups: array<array{title: string, questions: array<array{text: string, type: string, required: bool}>}>} $data */
    public function saveDraft(array $data, ?FacultyQuestionnaire $record = null): FacultyQuestionnaire
    {
        $groups = [];
        $questionId = 0;

        foreach ($data['groups'] as $group) {
            $questions = [];
            foreach ($group['questions'] as $question) {
                $questions[++$questionId] = [
                    'text' => $question['text'],
                    'type' => $question['type'],
                    'required' => (bool) $question['required'],
                ];
            }
            $groups[] = ['title' => $group['title'], 'questions' => $questions];
        }

        return DB::transaction(function () use ($record, $data, $groups): FacultyQuestionnaire {
            $draft = $record ? FacultyQuestionnaire::query()->lockForUpdate()->findOrFail($record->getKey()) : new FacultyQuestionnaire;
            abort_if($draft->isLocked(), 403);
            $draft->fill([
                'title' => $data['title'],
                'instructions' => $data['instructions'] ?? null,
                'groups' => $groups,
            ])->save();

            return $draft;
        });
    }

    public function lock(FacultyQuestionnaire $record): void
    {
        DB::transaction(function () use ($record): void {
            $questionnaire = FacultyQuestionnaire::query()->lockForUpdate()->findOrFail($record->getKey());
            if (! $questionnaire->isLocked()) {
                $questionnaire->update(['locked_at' => now()]);
            }
        });
    }
}
