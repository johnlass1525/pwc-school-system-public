<?php

namespace App\Modules\Registrar\Filament\Resources\SchoolYears\Pages;

use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use Filament\Resources\Pages\EditRecord;

class EditSchoolYear extends EditRecord
{
    protected static string $resource = SchoolYearResource::class;
}
