<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Models\FacultyQuestionnaire;

class FacultyQuestionnairePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', FacultyEvaluation::class);
    }

    public function view(User $user, FacultyQuestionnaire $questionnaire): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, FacultyQuestionnaire $questionnaire): bool
    {
        return $this->viewAny($user) && ! $questionnaire->isLocked();
    }
}
