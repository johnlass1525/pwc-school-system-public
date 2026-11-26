<?php

namespace App\Modules\HR\Policies;

use App\Models\User;
use App\Modules\HR\Models\Employee;

class EmployeePolicy extends HrSetupPolicy
{
    /** Government IDs, bank account and pay rates. */
    public function viewSensitive(User $user, Employee $employee): bool
    {
        return $user->can('hr.manage');
    }
}
