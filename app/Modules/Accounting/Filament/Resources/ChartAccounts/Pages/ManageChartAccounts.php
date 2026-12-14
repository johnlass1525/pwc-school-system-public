<?php

namespace App\Modules\Accounting\Filament\Resources\ChartAccounts\Pages;

use App\Modules\Accounting\Filament\Resources\ChartAccounts\ChartAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageChartAccounts extends ManageRecords
{
    protected static string $resource = ChartAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New account')];
    }
}
