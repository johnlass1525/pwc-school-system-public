<?php

namespace App\Modules\Accounting\Filament\Resources\ExcludedSubjects\Pages;

use App\Modules\Accounting\Filament\Resources\ExcludedSubjects\ExcludedSubjectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageExcludedSubjects extends ManageRecords
{
    protected static string $resource = ExcludedSubjectResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Exclude a subject')];
    }
}
