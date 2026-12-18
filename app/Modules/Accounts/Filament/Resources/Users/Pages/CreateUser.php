<?php

namespace App\Modules\Accounts\Filament\Resources\Users\Pages;

use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Filament\SystemAdministrationMenu;
use App\Modules\Accounts\Services\AccountService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected static ?string $title = 'New user account';

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(AccountService::class)->create(
                auth()->user(),
                $data,
                array_values($data['roles'] ?? []),
                ($data['employee_id'] ?? null) ? (int) $data['employee_id'] : null,
                ...app(AccountService::class)->splitTickedPages(array_values($data['roles'] ?? []), UserResource::pagesFromForm($data)),
            );
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $field) => [$field === 'pages' ? 'data.'.UserResource::pageField(SystemAdministrationMenu::GROUP) : "data.{$field}" => $m])->all()
            );
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return "Account {$this->record->username} created";
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
