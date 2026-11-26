<?php

namespace App\Modules\Accounts\Filament\Resources\Users\Pages;

use App\Models\User;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Services\AccountService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->record;

        return [
            ...$data,
            'roles' => $user->roles()->pluck('name')->all(),
            'employee_id' => $user->employee?->id,
        ];
    }

    /** @param  User  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(AccountService::class)->update(
                auth()->user(),
                $record,
                $data,
                array_values($data['roles'] ?? []),
                ($data['employee_id'] ?? null) ? (int) $data['employee_id'] : null,
            );
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all()
            );
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
