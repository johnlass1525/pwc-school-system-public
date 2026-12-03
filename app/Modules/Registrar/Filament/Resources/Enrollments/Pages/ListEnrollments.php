<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\Pages;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEnrollments extends ListRecords
{
    protected static ?string $title = 'Advise a student';

    protected static string $resource = EnrollmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Enroll student'),
        ];
    }
}
