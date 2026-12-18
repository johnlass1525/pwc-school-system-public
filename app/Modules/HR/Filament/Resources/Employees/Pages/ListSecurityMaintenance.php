<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSecurityMaintenance extends ListRecords
{
    protected static string $resource = SecurityMaintenanceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New Guard / Maintenance record')];
    }
}
