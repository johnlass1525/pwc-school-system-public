<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Models\FacultyEvaluation;

class FacultyEvaluationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active !== false
            && ($user->hasRole('hr_officer') || LeaveRequestPolicy::canReviewApplications($user)
                || ($user->can('hr.evaluate') && LeaveRequestPolicy::hasActiveHrdPosition($user)));
    }

    public function view(User $user, FacultyEvaluation $evaluation): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, FacultyEvaluation $evaluation): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, FacultyEvaluation $evaluation): bool
    {
        return $this->viewAny($user);
    }
}
