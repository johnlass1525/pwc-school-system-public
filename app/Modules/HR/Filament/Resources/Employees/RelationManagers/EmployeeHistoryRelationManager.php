<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

abstract class EmployeeHistoryRelationManager extends RelationManager
{
    protected static string $createLabel = 'Add record';

    /** @var class-string<\App\Modules\HR\Filament\Pages\EmployeeHistoryPage> */
    protected const HISTORY_PAGE = '';

    protected const HISTORY_SCREEN = null;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Employee && $pageClass === static::HISTORY_PAGE
            && (static::HISTORY_SCREEN === null ? $pageClass::canAccess() : $pageClass::canAccessScreen(static::HISTORY_SCREEN))
            && EmployeeResource::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        return $table->headerActions([CreateAction::make()->label(static::$createLabel)])
            ->recordActions([ViewAction::make(), EditAction::make(), DeleteAction::make()]);
    }
}
