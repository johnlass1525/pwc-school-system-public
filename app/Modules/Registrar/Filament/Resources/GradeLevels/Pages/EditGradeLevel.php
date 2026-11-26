<?php

namespace App\Modules\Registrar\Filament\Resources\GradeLevels\Pages;

use App\Modules\Registrar\Filament\Resources\GradeLevels\GradeLevelResource;
use Filament\Resources\Pages\EditRecord;

class EditGradeLevel extends EditRecord
{
    protected static string $resource = GradeLevelResource::class;

    public function getTitle(): string
    {
        return $this->record->department->requiresProgram()
            ? $this->record->name
            : "{$this->record->name} subjects";
    }
}
