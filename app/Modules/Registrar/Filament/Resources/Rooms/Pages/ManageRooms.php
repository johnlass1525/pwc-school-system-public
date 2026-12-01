<?php

namespace App\Modules\Registrar\Filament\Resources\Rooms\Pages;

use App\Modules\Registrar\Filament\Resources\Rooms\RoomResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRooms extends ManageRecords
{
    protected static string $resource = RoomResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New room')->modalWidth('4xl')];
    }
}
