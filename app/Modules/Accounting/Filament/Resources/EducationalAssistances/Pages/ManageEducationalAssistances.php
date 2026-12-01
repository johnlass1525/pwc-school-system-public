<?php

namespace App\Modules\Accounting\Filament\Resources\EducationalAssistances\Pages;

use App\Modules\Accounting\Filament\Resources\EducationalAssistances\EducationalAssistanceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageEducationalAssistances extends ManageRecords
{
    protected static string $resource = EducationalAssistanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New adjustment type')
                ->mutateDataUsing(fn (array $data) => EducationalAssistanceResource::clean($data)),
        ];
    }
}
