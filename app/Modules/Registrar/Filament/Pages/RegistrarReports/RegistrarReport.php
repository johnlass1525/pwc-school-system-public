<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use UnitEnum;

/**
 * A Registrar menu page that is a table with filters and a Print button, like the Enrollment reports. Listed in the
 * sidebar by RegistrarMenu. Opening needs the page access and registrar.view; changing records needs
 * registrar.documents (canChange()).
 */
abstract class RegistrarReport extends EnrollmentReport
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    public static function canChange(): bool
    {
        return (bool) auth()->user()?->can('registrar.documents');
    }
}
