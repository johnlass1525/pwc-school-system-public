<?php

namespace App\Modules\Accounts\Filament\Resources\Users\Pages;

use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New account')];
    }
}
