<?php

namespace App\Modules\Accounting\Filament\Resources\FeeAdjustments\Pages;

use App\Modules\Accounting\Filament\Resources\FeeAdjustments\FeeAdjustmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFeeAdjustments extends ManageRecords
{
    protected static string $resource = FeeAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New adjustment')->modalWidth('3xl')
                ->mutateDataUsing(fn (array $data) => [...$data, 'adjusted_by' => auth()->id()]),
        ];
    }
}
