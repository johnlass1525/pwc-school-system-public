<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeDropdownOptions;
use App\Modules\HR\Services\EmployeeService;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    #[Locked]
    public ?int $contractId = null;

    /** @var array<string, string> */
    #[Locked]
    public array $competencyRevisions = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Employee $employee */
        $employee = $this->getRecord();
        $contract = $employee->currentContract;
        $this->contractId = $contract?->id;
        $this->competencyRevisions = $employee->competencyRevisions();

        return [
            ...EmployeeDropdownOptions::fillLabels($employee, $data),
            'current_contract_end' => $contract?->ends_on?->toDateString(),
            'personnel_details' => $employee->personnel_details,
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Employee $record */
        try {
            return app(EmployeeService::class)->updatePersonalData($record, $data, $this->contractId, $this->competencyRevisions);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(
                collect($exception->errors())->mapWithKeys(fn (array $messages, string $field): array => ["data.{$field}" => $messages])->all()
            );
        }
    }

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
