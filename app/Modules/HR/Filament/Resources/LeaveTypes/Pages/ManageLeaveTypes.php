<?php

namespace App\Modules\HR\Filament\Resources\LeaveTypes\Pages;

use App\Modules\HR\Filament\Resources\LeaveTypes\LeaveTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeaveTypes extends ManageRecords
{
    protected static string $resource = LeaveTypeResource::class;

    protected static ?string $title = 'Leave Setting';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
