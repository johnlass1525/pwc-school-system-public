<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Pages\SecurityMaintenanceFiles;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewSecurityMaintenance extends ViewRecord
{
    protected static string $resource = SecurityMaintenanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print201')->label('Print 201 File')
                ->visible(fn (): bool => SecurityMaintenanceFiles::canAccess())
                ->url(fn (): string => route('documents.security-maintenance-201', $this->record))->openUrlInNewTab(),
            EditAction::make(),
        ];
    }
}
