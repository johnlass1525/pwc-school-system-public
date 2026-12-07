<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Services\EmployeeService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected static ?string $title = 'Hire employee';

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(EmployeeService::class)->hire($data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $messages, string $field): array => ["data.{$field}" => $messages])->all()
            );
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return "Employee added as {$this->record->employee_no}";
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
