<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Accounts\Support\PageAccess;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Pages of the Admission menu (old system's admission menu): Courses Offered, Courses Curriculum, Courses Fees and
 * Accredited Schools List on their own; the Student's Info Mgmt and Search dropdowns (AdmissionDropdownPage).
 * Each needs its page access and students.view (the Recruitment Info page students.update).
 */
abstract class AdmissionPage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Admission';

    protected static string $permission = 'students.view';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can(static::$permission);
    }
}
