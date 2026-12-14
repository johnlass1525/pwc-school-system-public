<?php

namespace App\Modules\Payroll\Filament\Resources\PayItems\Pages;

use App\Modules\Payroll\Filament\Resources\PayItems\PayItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePayItems extends ManageRecords
{
    protected static string $resource = PayItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
