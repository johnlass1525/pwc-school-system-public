<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;

class SecurityMaintenancePunchHistory extends BiometricPunchHistory
{
    protected static ?string $slug = 'security-maintenance-punch-history';

    protected static ?string $title = 'Kiosk Punch History';

    protected static string|\UnitEnum|null $navigationGroup = SecurityMaintenanceResource::GROUP;

    protected static ?string $navigationParentItem = null;

    protected static ?int $navigationSort = 40;

    protected static bool $securityMaintenanceOnly = true;

    public static function canAccess(): bool
    {
        return SecurityMaintenanceDtr::canAccess();
    }
}
