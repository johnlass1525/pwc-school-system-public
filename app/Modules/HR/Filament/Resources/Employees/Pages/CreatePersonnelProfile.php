<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;

class CreatePersonnelProfile extends CreateEmployee
{
    protected static ?string $title = 'New Personnel Profile';

    #[Unexposed]
    public static function canAccess(array $parameters = []): bool
    {
        return PageAccess::allows(static::class) && EmployeeResource::canCreate();
    }

    #[Unexposed]
    public static function authorizeResourceAccess(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function form(Schema $schema): Schema
    {
        return EmployeeResource::form($schema, basicProfile: true);
    }

    protected function getRedirectUrl(): string
    {
        return EmployeeResource::canAccess() ? parent::getRedirectUrl()
            : EmployeeResource::getUrl('profile-edit', ['record' => $this->record]);
    }
}
