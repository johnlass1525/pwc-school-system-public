<?php

namespace App\Modules\Registrar\Filament\Resources\SchoolYears\Pages;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Resources\Pages\CreateRecord;

class CreateSchoolYear extends CreateRecord
{
    protected static string $resource = SchoolYearResource::class;

    /** A new school year gets its standard terms: full year, two semesters and summer. */
    protected function afterCreate(): void
    {
        /** @var SchoolYear $year */
        $year = $this->record;

        foreach (TermType::cases() as $type) {
            $year->terms()->create(['type' => $type]);
        }

        if (! SchoolYear::current()) {
            $year->makeCurrent();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
