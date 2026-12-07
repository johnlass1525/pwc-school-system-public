<?php

namespace App\Modules\Students\Filament\Resources\Students\Pages;

use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditStudent extends EditRecord
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            Action::make('studentPassword')->label('Student Password')
                ->visible(fn (): bool => StudentPassword::canAccess())
                ->url(fn (): string => StudentPassword::getUrl(['student' => $this->getRecord()->getKey()])),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
