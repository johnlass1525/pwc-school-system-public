<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Arr;

class EditPersonnelProfile extends EditEmployee
{
    protected static ?string $title = 'Edit Personnel Profile';

    private const PROFILE_FIELDS = [
        'employee_no', 'first_name', 'middle_name', 'last_name', 'sex', 'birthdate',
        'photo_path', 'contact_no', 'address', 'college', 'department_id', 'position_id',
        'date_hired', 'employment_status', 'planned_contract_end', 'current_contract_end',
    ];

    #[Unexposed]
    public static function authorizeResourceAccess(): void
    {
        CreatePersonnelProfile::authorizeResourceAccess();
    }

    public function form(Schema $schema): Schema
    {
        return EmployeeResource::form($schema, basicProfile: true);
    }

    protected function getAllRelationManagers(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return EmployeeResource::canAccess() ? parent::getHeaderActions() : [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return Arr::only(parent::mutateFormDataBeforeFill($data), self::PROFILE_FIELDS);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return Arr::only($data, self::PROFILE_FIELDS);
    }

    protected function getRedirectUrl(): string
    {
        return EmployeeResource::getUrl('profile-edit', ['record' => $this->record]);
    }
}
