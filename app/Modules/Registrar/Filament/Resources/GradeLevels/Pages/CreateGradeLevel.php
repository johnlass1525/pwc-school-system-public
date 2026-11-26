<?php

namespace App\Modules\Registrar\Filament\Resources\GradeLevels\Pages;

use App\Modules\Registrar\Filament\Resources\GradeLevels\GradeLevelResource;
use Filament\Resources\Pages\CreateRecord;

class CreateGradeLevel extends CreateRecord
{
    protected static string $resource = GradeLevelResource::class;
}
