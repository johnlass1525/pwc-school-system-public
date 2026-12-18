<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditSecurityMaintenance extends EditRecord
{
    protected static string $resource = SecurityMaintenanceResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }
}
