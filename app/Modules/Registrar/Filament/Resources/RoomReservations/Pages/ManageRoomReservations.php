<?php

namespace App\Modules\Registrar\Filament\Resources\RoomReservations\Pages;

use App\Modules\Registrar\Filament\Resources\RoomReservations\RoomReservationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRoomReservations extends ManageRecords
{
    protected static string $resource = RoomReservationResource::class;

    protected ?string $heading = 'Reserve room (for activity)';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Reserve a room')->using(fn (array $data) => RoomReservationResource::saveReservation($data))];
    }
}
