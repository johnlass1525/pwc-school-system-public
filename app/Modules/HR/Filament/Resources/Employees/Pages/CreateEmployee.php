<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Services\EmployeeService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected static ?string $title = 'Hire employee';

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(EmployeeService::class)->hire(Arr::except($data, ['contract']), $data['contract']);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.contract.{$field}" => $m])->all()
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
