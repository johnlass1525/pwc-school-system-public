<?php

namespace App\Modules\Students\Filament\Resources\Students\Pages;

use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Services\StudentService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;

    protected static ?string $title = 'Registration';

    protected function handleRecordCreation(array $data): Model
    {
        return app(StudentService::class)->register(
            Arr::except($data, ['guardians']),
            array_values($data['guardians'] ?? []),
        );
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return "Student registered as {$this->record->student_no}";
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
