<?php

namespace App\Modules\HR\Filament\Resources\LeaveRequests\Pages;

use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageLeaveRequests extends ManageRecords
{
    protected static string $resource = LeaveRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('File leave')
                ->modalHeading('File leave')
                ->using(fn (array $data, Action $action) => LeaveRequestResource::fileFromForm($data, $action))
                ->successNotificationTitle('Leave filed for approval'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Pending')->modifyQueryUsing(fn (Builder $query) => $query->where('status', LeaveStatus::Pending)),
            'approved' => Tab::make('Approved')->modifyQueryUsing(fn (Builder $query) => $query->where('status', LeaveStatus::Approved)),
            'all' => Tab::make('All'),
        ];
    }
}
