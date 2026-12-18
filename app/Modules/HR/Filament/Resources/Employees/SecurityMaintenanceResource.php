<?php

namespace App\Modules\HR\Filament\Resources\Employees;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SecurityMaintenanceResource extends EmployeeResource
{
    public const GROUP = 'Security & Maintenance Management';

    protected static bool $shouldRegisterNavigation = true;

    protected static bool $requiresSecurityMaintenanceType = true;

    protected static ?string $slug = 'security-maintenance-personnel';

    protected static string|\UnitEnum|null $navigationGroup = self::GROUP;

    protected static ?string $navigationLabel = 'Personal Data';

    protected static ?int $navigationSort = 10;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('security_maintenance_type');
    }

    public static function table(Table $table): Table
    {
        $table = parent::table($table);

        return $table
            ->pushColumns([TextColumn::make('security_maintenance_type')->label('Designation')->badge()])
            ->pushFilters([SelectFilter::make('security_maintenance_type')->label('Designation')->options(SecurityMaintenanceType::class)]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSecurityMaintenance::route('/'),
            'create' => Pages\CreateSecurityMaintenance::route('/create'),
            'view' => Pages\ViewSecurityMaintenance::route('/{record}'),
            'edit' => Pages\EditSecurityMaintenance::route('/{record}/edit'),
        ];
    }
}
