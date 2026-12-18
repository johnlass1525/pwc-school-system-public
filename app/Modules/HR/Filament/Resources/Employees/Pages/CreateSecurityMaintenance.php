<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSecurityMaintenance extends CreateRecord
{
    protected static string $resource = SecurityMaintenanceResource::class;

    protected function getRedirectUrl(): string
    {
        return SecurityMaintenanceResource::getUrl('view', ['record' => $this->record]);
    }
}
